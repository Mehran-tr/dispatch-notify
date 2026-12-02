<?php

declare(strict_types=1);

namespace App\Delivery\Application\DeliverToDevice;

use App\Delivery\Application\ChannelSenderRegistry;
use App\Delivery\Domain\Channel\PushMessage;
use App\Delivery\Domain\Channel\SendResult;
use App\Delivery\Domain\Delivery;
use App\Delivery\Domain\DeliveryId;
use App\Delivery\Domain\DeliveryRepository;
use App\Delivery\Domain\DeliveryStatus;
use App\Delivery\Domain\FailureKind;
use App\Delivery\Domain\RetryPolicy;
use App\Shared\Application\Bus\MessagePublisher;
use App\Shared\Application\Contract\Device;
use App\Shared\Application\Contract\DeviceDirectory;
use App\Shared\Application\Message\DeliverToDevice;
use App\Shared\Application\Message\DeviceUnreachable;
use App\Shared\Application\Metrics\Metric;
use App\Shared\Application\Metrics\Metrics;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\ClientAppId;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Idempotent, attempt-aware consumer, batch-capable: claim each -> send all concurrently -> record each.
 *
 * - Workers hand over up to DELIVERY_BATCH_SIZE messages at once (DeliverToDeviceBatchHandler);
 *   the provider calls of a batch go out concurrently, so a worker pays one round-trip per batch,
 *   not one per message. That is the v0.5 throughput change (ADR-0010).
 * - The provider calls happen outside any DB transaction, so a slow push service never holds a
 *   connection or row locks.
 * - "Device gone" is published as DeviceUnreachable in the *same* transaction as the result
 *   (outbox transport), so the subscription is deactivated exactly when the failure is recorded.
 * - Retry messages are published *after* their commit. If one were published before, a fast
 *   consumer could read the row before the commit, see "sending", and drop it as a duplicate.
 *   If the process dies between commit and publish, the reaper finds the overdue retry.
 */
final readonly class DeliverToDeviceHandler
{
    public function __construct(
        private DeliveryRepository $deliveries,
        private DeviceDirectory $devices,
        private ChannelSenderRegistry $senders,
        private TransactionManager $transactions,
        private MessagePublisher $publisher,
        private RetryPolicy $retryPolicy,
        private Metrics $metrics,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(DeliverToDevice $message): void
    {
        $this->deliverAll([$message]);
    }

    /** @param list<DeliverToDevice> $messages */
    public function deliverAll(array $messages): void
    {
        $this->metrics->observe(Metric::DELIVERY_BATCH_SIZE, \count($messages));

        /** @var list<array{DeliverToDevice, Delivery, ?Device}> $claimed */
        $claimed = [];
        foreach ($messages as $message) {
            $clientAppId = ClientAppId::fromString($message->clientAppId);
            $device = $this->devices->find($clientAppId, $message->subscriptionId);

            $delivery = $this->transactions->run(fn (): ?Delivery => $this->claim($message, $clientAppId, $device));
            if (null === $delivery) {
                $this->metrics->increment(Metric::DELIVERIES, ['channel' => $device->channel ?? 'unknown', 'outcome' => 'skipped']);
                $this->logger->info('Stale or duplicate delivery message ignored', $this->context($message));
                continue;
            }

            $claimed[] = [$message, $delivery, $device];
        }

        if ([] === $claimed) {
            return;
        }

        $results = $this->attemptAll($claimed);

        foreach ($claimed as $i => [$message, $delivery, $device]) {
            $this->recordOutcome($message, $delivery, $device->channel ?? 'unknown', $results[$i]);
        }
    }

    private function claim(DeliverToDevice $message, ClientAppId $clientAppId, ?Device $device): ?Delivery
    {
        $now = $this->clock->now();
        $existing = $this->deliveries->byNotificationAndDevice($message->notificationId, $message->subscriptionId);

        if (null === $existing) {
            if (1 !== $message->attempt) {
                return null; // a retry for a delivery we have no record of (e.g. dropped by retention)
            }

            $delivery = Delivery::claim(DeliveryId::generate(), $clientAppId, $message->notificationId, $message->subscriptionId, $device->channel ?? 'unknown', $now);
            $this->deliveries->save($delivery);

            return $delivery;
        }

        if (!$existing->beginAttempt($message->attempt, $now)) {
            return null;
        }
        $this->deliveries->save($existing);

        return $existing;
    }

    /**
     * @param list<array{DeliverToDevice, Delivery, ?Device}> $claimed
     *
     * @return array<int, SendResult> keyed like $claimed
     */
    private function attemptAll(array $claimed): array
    {
        $results = [];
        /** @var array<string, array<int, PushMessage>> $byChannel */
        $byChannel = [];

        foreach ($claimed as $i => [$message, , $device]) {
            $blocked = $this->precheck($message, $device);
            if (null !== $blocked || null === $device) {
                $results[$i] = $blocked ?? SendResult::permanentFailure('Device not found.');
                continue;
            }

            $byChannel[$device->channel][$i] = new PushMessage(
                $device->channel,
                $device->address,
                $device->credentials,
                $message->payload,
                $message->ttlSeconds,
                $message->urgency,
                $message->topic,
                $message->clientAppId,
            );
        }

        foreach ($byChannel as $channel => $pushes) {
            foreach ($this->sendThroughChannel($channel, array_values($pushes)) as $position => $result) {
                $results[array_keys($pushes)[$position]] = $result;
            }
        }

        return $results;
    }

    private function precheck(DeliverToDevice $message, ?Device $device): ?SendResult
    {
        if (null === $device) {
            return SendResult::permanentFailure('Device not found.');
        }
        if (!$device->active) {
            return SendResult::permanentFailure('Device is no longer active.');
        }
        if ($this->clock->now() > new \DateTimeImmutable($message->expiresAt)) {
            return SendResult::permanentFailure('Notification expired before it could be sent.');
        }

        return null;
    }

    /**
     * @param list<PushMessage> $pushes
     *
     * @return list<SendResult>
     */
    private function sendThroughChannel(string $channel, array $pushes): array
    {
        $sender = $this->senders->for($channel);
        if (null === $sender) {
            return array_fill(0, \count($pushes), SendResult::permanentFailure(\sprintf('No sender configured for channel "%s".', $channel)));
        }

        $started = hrtime(true);
        try {
            $results = $sender->sendBatch($pushes);
        } catch (\Throwable $e) {
            // Senders return provider errors as results; an exception means a bug or misconfiguration.
            $this->logger->error('Channel sender threw', ['exception' => $e, 'channel' => $channel]);
            $results = array_fill(0, \count($pushes), SendResult::transientFailure('Sender error: '.$e->getMessage()));
        }
        $this->metrics->observe(Metric::PROVIDER_BATCH_SECONDS, (hrtime(true) - $started) / 1e9, ['channel' => $channel]);

        $ordered = [];
        foreach (array_keys($pushes) as $position) {
            $ordered[] = $results[$position] ?? SendResult::transientFailure('Sender returned no result for this message.');
        }

        return $ordered;
    }

    private function recordOutcome(DeliverToDevice $message, Delivery $delivery, string $channel, SendResult $result): void
    {
        $retryInSeconds = $this->transactions->run(function () use ($delivery, $result, $message): ?int {
            $now = $this->clock->now();
            $retryIn = $delivery->record($result, $now, $this->retryPolicy, new \DateTimeImmutable($message->expiresAt));
            $this->deliveries->save($delivery);

            if ($result->deviceGone) {
                $this->publisher->publish(new DeviceUnreachable(
                    $message->clientAppId,
                    $message->subscriptionId,
                    $result->reason ?? 'Device unreachable',
                    $now->format(\DATE_ATOM),
                ));
            }

            return $retryIn;
        });

        if (null !== $retryInSeconds) {
            $this->publisher->publish($message->withAttempt($delivery->attempts() + 1), $retryInSeconds);
        }

        $this->metrics->increment(Metric::DELIVERIES, ['channel' => $channel, 'outcome' => self::outcome($delivery)]);
        $this->logger->info('Delivery attempted', $this->context($message) + [
            'status' => $delivery->status()->value,
            'providerStatus' => $result->providerStatus ?? 0,
            'retryInSeconds' => $retryInSeconds ?? 0,
        ]);
    }

    private static function outcome(Delivery $delivery): string
    {
        return match ($delivery->status()) {
            DeliveryStatus::Sent => 'sent',
            DeliveryStatus::Retrying => 'retry',
            DeliveryStatus::Failed => FailureKind::Transient === $delivery->failureKind() ? 'failed_transient' : 'failed_permanent',
            DeliveryStatus::Sending => 'skipped',
        };
    }

    /** @return array<string, int|string> */
    private function context(DeliverToDevice $message): array
    {
        return ['notificationId' => $message->notificationId, 'subscriptionId' => $message->subscriptionId, 'attempt' => $message->attempt];
    }
}
