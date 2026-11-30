<?php

declare(strict_types=1);

namespace App\Delivery\Domain;

enum FailureKind: string
{
    /** Retrying cannot help: device gone (404/410), payload rejected, message expired... */
    case Permanent = 'permanent';
    /** Might succeed later: rate limited (429), provider 5xx, timeout. Retried with backoff. */
    case Transient = 'transient';
}
