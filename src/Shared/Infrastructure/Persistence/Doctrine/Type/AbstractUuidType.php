<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine\Type;

use App\Shared\Domain\AbstractUuid;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\GuidType;

/**
 * Maps a typed UUID value object to a native UUID column (PostgreSQL `uuid`).
 *
 * @template T of AbstractUuid
 */
abstract class AbstractUuidType extends GuidType
{
    /** @return class-string<T> */
    abstract protected function valueObjectClass(): string;

    /** @return T|null */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?AbstractUuid
    {
        if (null === $value) {
            return null;
        }

        if (!\is_string($value)) {
            throw new \InvalidArgumentException(\sprintf('Expected UUID string from database, got %s.', get_debug_type($value)));
        }

        return $this->valueObjectClass()::fromString($value);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof AbstractUuid) {
            return $value->toString();
        }

        if (\is_string($value)) {
            return $this->valueObjectClass()::fromString($value)->toString();
        }

        throw new \InvalidArgumentException(\sprintf('Cannot convert %s to a UUID.', get_debug_type($value)));
    }
}
