<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\Contract\NotificationRenderer;
use App\Shared\Application\Contract\RenderedNotification;

final class StubNotificationRenderer implements NotificationRenderer
{
    /** @var array<string, RenderedNotification> */
    private array $rendered = [];

    public function add(RenderedNotification $notification): self
    {
        $this->rendered[$notification->notificationId] = $notification;

        return $this;
    }

    public static function notification(string $notificationId, string $expiresAt = '2026-11-29T12:00:00+00:00'): RenderedNotification
    {
        return new RenderedNotification('0192f0c1-0000-7000-8000-00000000c11e', $notificationId, '{"title":"Hi"}', 3600, 'normal', 'order-42', $expiresAt, 'transactional');
    }

    public function render(string $notificationId): ?RenderedNotification
    {
        return $this->rendered[$notificationId] ?? null;
    }
}
