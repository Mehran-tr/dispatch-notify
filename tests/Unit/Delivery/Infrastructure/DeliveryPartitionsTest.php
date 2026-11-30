<?php

declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Infrastructure;

use App\Delivery\Infrastructure\Persistence\Doctrine\DeliveryPartitions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV7;

final class DeliveryPartitionsTest extends TestCase
{
    public function testLowerBoundEmbedsTheMillisecondTimestamp(): void
    {
        self::assertSame('01a19467-e800-7000-8000-000000000000', DeliveryPartitions::uuidV7LowerBound(new \DateTimeImmutable('2026-11-01 00:00:00 UTC')));
    }

    public function testEveryUuidV7FromTheMonthFallsInsideItsPartition(): void
    {
        $start = new \DateTimeImmutable('2026-12-01 00:00:00 UTC');
        $lower = DeliveryPartitions::uuidV7LowerBound($start);
        $upper = DeliveryPartitions::uuidV7LowerBound($start->modify('+1 month'));

        foreach (['2026-12-01 00:00:00.000', '2026-12-15 12:34:56.789', '2026-12-31 23:59:59.999'] as $at) {
            $uuid = (new UuidV7(UuidV7::generate(new \DateTimeImmutable($at.' UTC'))))->toRfc4122();

            // PostgreSQL compares UUIDs byte-wise, which equals comparing the lowercase hex strings.
            self::assertGreaterThanOrEqual(0, strcmp($uuid, $lower), $at);
            self::assertLessThan(0, strcmp($uuid, $upper), $at);
        }

        self::assertTrue(Uuid::isValid($lower));
    }

    public function testPartitionStatementForAMonth(): void
    {
        $sql = DeliveryPartitions::createStatements(new \DateTimeImmutable('2026-11-29 15:00:00', new \DateTimeZone('Europe/Berlin')));

        self::assertSame(
            ["CREATE TABLE IF NOT EXISTS deliveries_y2026m11 PARTITION OF deliveries FOR VALUES FROM ('01a19467-e800-7000-8000-000000000000') TO ('01a22ee6-b000-7000-8000-000000000000')"],
            $sql,
        );
    }
}
