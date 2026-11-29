<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

/**
 * Base class for every business-rule violation. The HTTP layer maps these to 4xx responses;
 * anything that is not a DomainException is treated as an unexpected 5xx.
 */
abstract class DomainException extends \DomainException
{
}
