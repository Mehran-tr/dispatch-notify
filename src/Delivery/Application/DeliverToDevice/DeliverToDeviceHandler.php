<?php

declare(strict_types=1);

namespace App\Delivery\Application\DeliverToDevice;

use App\Delivery\Application\ChannelSenderRegistry;
use App\Delivery\Domain\Channel\PushMessage;
use App\Delivery\Domain\Channel\SendResult;
use App\Delivery\Domain\Delivery;
use App\Delivery\Domain\DeliveryId;
use App\Delivery\Domain\DeliveryRepository;
use App\Shared\Application\Bus\AsyncMessageHandler;
use App\Shared\Application\Contract\Device;
use App\Shared\Application\Contract\DeviceDirectory;
use App\Shared\Application\Message\DeliverToDevice;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\ClientAppId;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Idempotent consumer: claim -> send -> record, in two short transactions.
 *
 * The provider HTTP call happens *outside* any DB transaction, so a slow push service never
 * holds a database connection or row locks.
 *
 * Known v0.2 limitation: a worker that dies between claim and record leaves the delivery in
 * "sending". v0.3 adds retries and a reaper for stale claims.
 */
final readonly class DeliverToDeviceHandler implements AsyncMessageHandler
{
    public function __construct(
        private DeliveryRepository $deliveries,
        private DeviceDirectory $devices,
        private ChannelSenderRegistry $senders,
        private TransactionManager $transactions,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(DeliverToDevice $message): void
    {
        $clientAppId = ClientAppId::fromString($message->clientAppId);
        $device = $this->devices->find($clientAppId, $message->subscriptionId);

        $delivery = $this->transactions->run(function () use ($message, $clientAppId, $device): ?Delivery {
            if (null !== $this->deliveries->byNotificationAndDevice($message->notificationId, $message->subscriptionId)) {
                return null;
            }

            $delivery = Delivery::claim(
                DeliveryId::generate(),
                $clientAppId,
                $message->notificationId,
                $message->subscriptionId,
                $device->channel ?? 'unknown',
                $this->clock->now(),
            );
            $this->deliveries->save($delivery);

            return $delivery;
        });

        if (null === $delivery) {
            $this->logger->info('Duplicate delivery message ignored', ['notificationId' => $message->notificationId, 'subscriptionId' => $message->subscriptionId]);

            return;
        }

        $result = $this->attempt($message, $device);

        $this->transactions->run(function () use ($delivery, $result): void {
            $delivery->record($result, $this->clock->now());
            $this->deliveries->save($delivery);
        });

        $this->logger->info('Delivery attempted', [
            'notificationId' => $message->notificationId,
            'subscriptionId' => $message->subscriptionId,
            'status' => $delivery->status()->value,
            'providerStatus' => $result->providerStatus,
        ]);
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
            ));
        } catch (\Throwable $e) {
            // Senders return provider errors as results; an exception means a bug or misconfiguration.
            $this->logger->error('Channel sender threw', ['exception' => $e, 'channel' => $device->channel]);

            return SendResult::transientFailure('Sender error: '.$e->getMessage());
        }
    }
}
