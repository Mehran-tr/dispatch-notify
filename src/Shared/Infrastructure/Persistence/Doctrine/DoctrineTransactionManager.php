<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use App\Shared\Application\Transaction\TransactionManager;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Explicit transaction boundary for worker code. Unlike EntityManager::wrapInTransaction() it
 * does not close the EntityManager on failure, so a long-running worker can keep going.
 * DBAL 4 turns nested calls into savepoints.
 */
final readonly class DoctrineTransactionManager implements TransactionManager
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function run(callable $operation): mixed
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();

        try {
            $result = $operation();
            $this->em->flush();
            $connection->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            // Only the outermost boundary may discard the unit of work; a failing nested call
            // leaves the decision to its caller.
            if (0 === $connection->getTransactionNestingLevel()) {
                $this->em->clear();
            }

            throw $e;
        }
    }
}
