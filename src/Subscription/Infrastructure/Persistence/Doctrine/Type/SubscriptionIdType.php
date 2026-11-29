<?php

declare(strict_types=1);

namespace App\Subscription\Infrastructure\Persistence\Doctrine\Type;

use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractUuidType;
use App\Subscription\Domain\SubscriptionId;

/** @extends AbstractUuidType<SubscriptionId> */
final class SubscriptionIdType extends AbstractUuidType
{
    protected function valueObjectClass(): string
    {
        return SubscriptionId::class;
    }
}
