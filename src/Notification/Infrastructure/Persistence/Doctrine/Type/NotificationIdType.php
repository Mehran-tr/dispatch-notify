<?php

declare(strict_types=1);

namespace App\Notification\Infrastructure\Persistence\Doctrine\Type;

use App\Notification\Domain\NotificationId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractUuidType;

/** @extends AbstractUuidType<NotificationId> */
final class NotificationIdType extends AbstractUuidType
{
    protected function valueObjectClass(): string
    {
        return NotificationId::class;
    }
}
