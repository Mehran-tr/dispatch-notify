<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

/** A requested resource does not exist (or is not visible to the caller). Maps to HTTP 404. */
abstract class NotFound extends DomainException
{
}
