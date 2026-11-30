<?php

declare(strict_types=1);

namespace App\Notification\Infrastructure\Contract;

use App\Notification\Application\Rendering\NotificationRendering;
use App\Notification\Domain\NotificationId;
use App\Notification\Domain\NotificationRepository;
use App\Shared\Application\Contract\NotificationRenderer;
use App\Shared\Application\Contract\RenderedNotification;
use App\Shared\Domain\Exception\InvalidValue;

/** Publishes rendered notifications through the Shared contract. */
final readonly class RepositoryNotificationRenderer implements NotificationRenderer
{
    public function __construct(private NotificationRepository $notifications)
    {
    }

    public function render(string $notificationId): ?RenderedNotification
    {
        try {
            $notification = $this->notifications->get(NotificationId::fromString($notificationId));
        } catch (InvalidValue) {
            return null;
        }

        return null === $notification ? null : NotificationRendering::of($notification);
    }
}
