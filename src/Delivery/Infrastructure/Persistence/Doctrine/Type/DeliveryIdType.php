<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Persistence\Doctrine\Type;

use App\Delivery\Domain\DeliveryId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractUuidType;

/** @extends AbstractUuidType<DeliveryId> */
final class DeliveryIdType extends AbstractUuidType
{
    protected function valueObjectClass(): string
    {
        return DeliveryId::class;
    }
}
