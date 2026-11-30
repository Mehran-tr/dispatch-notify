<?php

declare(strict_types=1);

namespace App\Delivery\Application\RecoverDeliveries;

final readonly class RecoverDeliveries
{
    public function __construct(
        /** Batch size per run; the scheduler runs this every minute. */
        public int $limit = 500,
        /** Extra slack before an overdue retry counts as lost (queue backlog is not a failure). */
        public int $graceSeconds = 60,
    ) {
    }
}
