<?php

declare(strict_types=1);

namespace App\Notification\Application\FanOut;

use App\Notification\Domain\Notification;
use App\Notification\Domain\NotificationId;
use App\Notification\Domain\NotificationRepository;
use App\Shared\Application\Bus\AsyncMessageHandler;
use App\Shared\Application\Bus\MessagePublisher;
use App\Shared\Application\Contract\Device;
use App\Shared\Application\Contract\DeviceDirectory;
use App\Shared\Application\Message\DeliverToDevice;
use App\Shared\Application\Transaction\TransactionManager;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * 1 notification -> N DeliverToDevice messages (one per active device of the user).
 *
 * Failure model: if the process dies after publishing but before committing, the outbox
 * redelivers this job and the deliveries are published again. That is harmless because the
 * Delivery consumer is idempotent on (notificationId, subscriptionId). See ADR-0004.
 */
final readonly class FanOutNotificationHandler implements AsyncMessageHandler
{
    public function __construct(
        private NotificationRepository $notifications,
        private DeviceDirectory $devices,
        private MessagePublisher $publisher,
        private TransactionManager $transactions,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(FanOutNotification $message): void
    {
        $this->transactions->run(function () use ($message): void {
            $notification = $this->notifications->get(NotificationId::fromString($message->notificationId));
            if (null === $notification) {
                $this->logger->warning('Fan-out skipped: notification not found', ['notificationId' => $message->notificationId]);

                return;
            }

            if ($notification->dispatchedAt() instanceof \DateTimeImmutable) {
                return; // redelivered job, already fanned out
            }

            $devices = $this->devices->activeDevicesOf($notification->clientAppId(), $notification->userId());
            foreach ($devices as $device) {
                $this->publisher->publish($this->deliveryFor($notification, $device));
            }

            $notification->markDispatched(\count($devices), $this->clock->now());
            $this->notifications->save($notification);

            $this->logger->info('Notification fanned out', ['notificationId' => $message->notificationId, 'devices' => \count($devices)]);
        });
    }

    private function deliveryFor(Notification $notification, Device $device): DeliverToDevice
    {
        return new DeliverToDevice(
            clientAppId: $notification->clientAppId()->toString(),
            notificationId: $notification->id()->toString(),
            subscriptionId: $device->subscriptionId,
            payload: $notification->pushPayload(),
            ttlSeconds: $notification->ttlSeconds(),
            urgency: $notification->urgency()->value,
            topic: $notification->content()->tag(),
            expiresAt: $notification->expiresAt()->format(\DATE_ATOM),
        );
    }
}
