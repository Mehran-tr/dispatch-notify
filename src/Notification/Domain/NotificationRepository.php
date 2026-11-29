<?php

declare(strict_types=1);

namespace App\Notification\Domain;

use App\Shared\Domain\ClientAppId;

interface NotificationRepository
{
    public function save(Notification $notification): void;

    /** Tenant-scoped lookup for API reads. */
    public function byId(ClientAppId $clientAppId, NotificationId $id): ?Notification;

    /** Internal lookup for workers (the message already carries a trusted ID). */
    public function get(NotificationId $id): ?Notification;

    public function byIdempotencyKey(ClientAppId $clientAppId, IdempotencyKey $key): ?Notification;
}
