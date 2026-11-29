<?php

declare(strict_types=1);

namespace App\Subscription\Domain\Exception;

use App\Shared\Domain\Exception\NotFound;
use App\Subscription\Domain\SubscriptionId;

final class SubscriptionNotFound extends NotFound
{
    public static function withId(SubscriptionId $id): self
    {
        return new self(\sprintf('Subscription "%s" was not found.', $id));
    }
}
