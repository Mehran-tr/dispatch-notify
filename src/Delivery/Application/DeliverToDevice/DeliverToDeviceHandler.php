<?php

declare(strict_types=1);

namespace App\Delivery\Application\DeliverToDevice;

use App\Delivery\Application\ChannelSenderRegistry;
use App\Delivery\Domain\Channel\PushMessage;
use App\Delivery\Domain\Channel\SendResult;
use App\Delivery\Domain\Delivery;
use App\Delivery\Domain\DeliveryId;
use App\Delivery\Domain\DeliveryRepository;
use App\Delivery\Domain\RetryPolicy;
use App\Shared\Application\Bus\AsyncMessageHandler;
use App\Shared\Application\Bus\MessagePublisher;
use App\Shared\Application\Contract\Device;
use App\Shared\Application\Contract\DeviceDirectory;
use App\Shared\Application\Message\DeliverToDevice;
use App\Shared\Application\Message\DeviceUnreachable;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\ClientAppId;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Idempotent, attempt-aware consumer: claim -> send -> record -> (maybe) schedule retry.
 *
 * - The provider HTTP call happens outside any DB transaction, so a slow push service never
 *   holds a connection or row locks.
 * - "Device gone" is published as DeviceUnreachable in the *same* transaction as the result
 *   (outbox transport), so the subscription is deactivated exactly when the failure is recorded.
 * - The retry message is published *after* the commit. If it were published before, a fast
 *   consumer could read the row before the commit, see "sending", and drop it as a duplicate.
 *   If the process dies between commit and publish, the reaper finds the overdue retry.
 */
final readonly class DeliverToDeviceHandler implements AsyncMessageHandler
{
    public function __construct(
        private DeliveryRepository $deliveries,
        private DeviceDirectory $devices,
        private ChannelSenderRegistry $senders,
        private TransactionManager $transactions,
        private MessagePublisher $publisher,
        private RetryPolicy $retryPolicy,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(DeliverToDevice $message): void
    {
        $clientAppId = ClientAppId::fromString($message->clientAppId);
        $device = $this->devices->find($clientAppId, $message->subscriptionId);

        $delivery = $this->transactions->run(fn (): ?Delivery => $this->claim($message, $clientAppId, $device));
        if (null === $delivery) {
            $this->logger->info('Stale or duplicate delivery message ignored', $this->context($message));

            return;
        }

        $result = $this->attempt($message, $device);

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

        $this->logger->info('Delivery attempted', $this->context($message) + [
            'status' => $delivery->status()->value,
            'providerStatus' => $result->providerStatus,
            'retryInSeconds' => $retryInSeconds,
        ]);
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

    private function attempt(DeliverToDevice $message, ?Device $device): SendResult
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

        $sender = $this->senders->for($device->channel);
        if (null === $sender) {
            return SendResult::permanentFailure(\sprintf('No sender configured for channel "%s".', $device->channel));
        }

        try {
            return $sender->send(new PushMessage(
                $device->channel,
                $device->address,
                $device->credentials,
                $message->payload,
                $message->ttlSeconds,
                $message->urgency,
                $message->topic,
                $message->clientAppId,
            ));
        } catch (\Throwable $e) {
            // Senders return provider errors as results; an exception means a bug or misconfiguration.
            $this->logger->error('Channel sender threw', ['exception' => $e, 'channel' => $device->channel]);

            return SendResult::transientFailure('Sender error: '.$e->getMessage());
        }
    }

    /** @return array<string, int|string> */
    private function context(DeliverToDevice $message): array
    {
        return ['notificationId' => $message->notificationId, 'subscriptionId' => $message->subscriptionId, 'attempt' => $message->attempt];
    }
}
