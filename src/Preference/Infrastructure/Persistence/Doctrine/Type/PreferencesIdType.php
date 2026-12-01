<?php

declare(strict_types=1);

namespace App\Preference\Infrastructure\Persistence\Doctrine\Type;

use App\Preference\Domain\PreferencesId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractUuidType;

/** @extends AbstractUuidType<PreferencesId> */
final class PreferencesIdType extends AbstractUuidType
{
    protected function valueObjectClass(): string
    {
        return PreferencesId::class;
    }
}
