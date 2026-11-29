<?php

declare(strict_types=1);

namespace App\Notification\Application\GetNotification;

use App\Notification\Domain\Exception\NotificationNotFound;
use App\Notification\Domain\NotificationId;
use App\Notification\Domain\NotificationRepository;
use App\Shared\Application\Bus\QueryHandler;
use App\Shared\Application\Contract\DeliveryStatusReader;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\Exception\InvalidValue;

final readonly class GetNotificationHandler implements QueryHandler
{
    public function __construct(
        private NotificationRepository $notifications,
        private DeliveryStatusReader $deliveries,
    ) {
    }

    public function __invoke(GetNotification $query): NotificationDetails
    {
        try {
            $id = NotificationId::fromString($query->notificationId);
        } catch (InvalidValue) {
            // A malformed ID cannot exist: answer like any unknown ID (404), not with 422.
            throw NotificationNotFound::withId($query->notificationId);
        }

        $notification = $this->notifications->byId(ClientAppId::fromString($query->clientAppId), $id)
            ?? throw NotificationNotFound::withId($id);

        return NotificationDetails::of($notification, $this->deliveries->forNotification($id->toString()));
    }
}
