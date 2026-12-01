<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

/** The request is valid but clashes with the resource's current state. Maps to HTTP 409. */
abstract class Conflict extends DomainException
{
}
