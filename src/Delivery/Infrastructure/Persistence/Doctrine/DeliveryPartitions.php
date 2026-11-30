<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;

/**
 * Monthly partitions of `deliveries`, keyed on notification_id (UUIDv7, so time-ordered).
 *
 * Why partition on the UUID instead of created_at: PostgreSQL requires every unique index on a
 * partitioned table to contain the partition key. Our idempotency key is
 * UNIQUE (notification_id, subscription_id); partitioning on notification_id keeps it enforceable.
 * See ADR-0007.
 *
 * Retention is a DROP TABLE of a whole month: instant, no VACUUM debt (unlike DELETE).
 */
final readonly class DeliveryPartitions
{
    private const string PARENT = 'deliveries';
    private const string NAME_PATTERN = '/^deliveries_y(\d{4})m(\d{2})$/';

    public function __construct(private Connection $connection)
    {
    }

    /**
     * Smallest UUIDv7 whose embedded timestamp is $at. Every UUIDv7 generated at or after $at sorts
     * at or above it (big-endian timestamp in the first 48 bits; version/variant bits follow).
     */
    public static function uuidV7LowerBound(\DateTimeImmutable $at): string
    {
        $hex = str_pad(dechex((int) $at->format('Uv')), 12, '0', \STR_PAD_LEFT);

        return \sprintf('%s-%s-7000-8000-000000000000', substr($hex, 0, 8), substr($hex, 8, 4));
    }

    public static function partitionName(\DateTimeImmutable $month): string
    {
        return \sprintf('%s_y%sm%s', self::PARENT, $month->format('Y'), $month->format('m'));
    }

    /** @return list<string> SQL statements that create the partition for $month (idempotent) */
    public static function createStatements(\DateTimeImmutable $month): array
    {
        $start = self::monthStart($month);
        $end = $start->modify('+1 month');

        return [\sprintf(
            "CREATE TABLE IF NOT EXISTS %s PARTITION OF %s FOR VALUES FROM ('%s') TO ('%s')",
            self::partitionName($start),
            self::PARENT,
            self::uuidV7LowerBound($start),
            self::uuidV7LowerBound($end),
        )];
    }

    /** @return list<string> partitions created */
    public function ensureAhead(\DateTimeImmutable $now, int $monthsAhead, bool $dryRun = false): array
    {
        $existing = $this->existing();
        $created = [];

        for ($i = 0; $i <= $monthsAhead; ++$i) {
            $month = self::monthStart($now)->modify(\sprintf('+%d month', $i));
            $name = self::partitionName($month);
            if (\in_array($name, $existing, true)) {
                continue;
            }

            if (!$dryRun) {
                foreach (self::createStatements($month) as $sql) {
                    $this->connection->executeStatement($sql);
                }
            }
            $created[] = $name;
        }

        return $created;
    }

    /** @return list<string> partitions dropped: those whose whole month ended before $cutoff */
    public function dropOlderThan(\DateTimeImmutable $cutoff, bool $dryRun = false): array
    {
        $dropped = [];

        foreach ($this->existing() as $name) {
            if (1 !== preg_match(self::NAME_PATTERN, $name, $m)) {
                continue;
            }

            $monthEnd = (new \DateTimeImmutable(\sprintf('%s-%s-01 00:00:00 UTC', $m[1], $m[2])))->modify('+1 month');
            if ($monthEnd > $cutoff) {
                continue;
            }

            if (!$dryRun) {
                $this->connection->executeStatement(\sprintf('DROP TABLE IF EXISTS %s', $name));
            }
            $dropped[] = $name;
        }

        return $dropped;
    }

    /** @return list<string> */
    public function existing(): array
    {
        /** @var list<string> $names */
        $names = $this->connection->fetchFirstColumn(
            'SELECT c.relname FROM pg_inherits i JOIN pg_class c ON c.oid = i.inhrelid JOIN pg_class p ON p.oid = i.inhparent WHERE p.relname = ? ORDER BY c.relname',
            [self::PARENT],
        );

        return $names;
    }

    private static function monthStart(\DateTimeImmutable $at): \DateTimeImmutable
    {
        return new \DateTimeImmutable($at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-01 00:00:00'), new \DateTimeZone('UTC'));
    }
}
