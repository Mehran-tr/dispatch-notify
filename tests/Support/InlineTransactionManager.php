<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\Transaction\TransactionManager;

final class InlineTransactionManager implements TransactionManager
{
    public int $runs = 0;

    public function run(callable $operation): mixed
    {
        ++$this->runs;

        return $operation();
    }
}
