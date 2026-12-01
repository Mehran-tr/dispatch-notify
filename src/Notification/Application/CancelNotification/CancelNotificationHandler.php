<?php

declare(strict_types=1);

namespace App\Notification\Application\CancelNotification;

use App\Notification\Domain\Exception\NotificationNotFound;
use App\Notification\Domain\NotificationId;
use App\Notification\Domain\NotificationRepository;
use App\Shared\Application\Bus\CommandHandler;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\Exception\InvalidValue;
use Psr\Clock\ClockInterface;

/**
 * The pending fan-out job stays in the outbox; when it fires it sees "cancelled" and stops.
 * Cheaper and race-free compared with hunting the queued message down.
 */
final readonly class CancelNotificationHandler implements CommandHandler
{
    public function __construct(
        private NotificationRepository $notifications,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(CancelNotification $command): void
    {
        try {
            $id = NotificationId::fromString($command->notificationId);
        } catch (InvalidValue) {
            throw NotificationNotFound::withId($command->notificationId);
        }

        $notification = $this->notifications->byId(ClientAppId::fromString($command->clientAppId), $id)
            ?? throw NotificationNotFound::withId($id);

        $notification->cancel($this->clock->now());
        $this->notifications->save($notification);
    }
}
