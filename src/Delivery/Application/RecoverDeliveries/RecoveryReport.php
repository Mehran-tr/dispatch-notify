<?php

declare(strict_types=1);

namespace App\Delivery\Application\RecoverDeliveries;

final readonly class RecoveryReport
{
    public function __construct(
        /** In-flight attempts whose lease expired (worker crashed mid-send) */
        public int $lostAttempts,
        /** Retries whose message never arrived (process died between commit and publish) */
        public int $overdueRetries,
        /** Deliveries that could not be recovered and were failed */
        public int $failed,
    ) {
    }

    public function total(): int
    {
        return $this->lostAttempts + $this->overdueRetries + $this->failed;
    }
}
