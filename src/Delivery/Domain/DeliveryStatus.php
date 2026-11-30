<?php

declare(strict_types=1);

namespace App\Delivery\Domain;

enum DeliveryStatus: string
{
    /** Claimed by a worker; the provider call is in flight. */
    case Sending = 'sending';
    /** The push service accepted the message (it then delivers to the device on its own schedule). */
    case Sent = 'sent';
    case Failed = 'failed';
}
