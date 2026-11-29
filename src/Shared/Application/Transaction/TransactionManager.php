<?php

declare(strict_types=1);

namespace App\Shared\Application\Transaction;

interface TransactionManager
{
    /**
     * Runs $operation in a transaction: pending changes are flushed and committed on success,
     * rolled back on any exception (which is re-thrown). Nested calls join the outer transaction.
     *
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public function run(callable $operation): mixed;
}
