<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Delivery\Infrastructure\Persistence\Doctrine\DeliveryPartitions;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * v0.3:
 *  - notifications.category (transactional | bulk lanes)
 *  - subscriptions.expired_at / expiry_reason (dead-token cleanup)
 *  - deliveries rebuilt as a table partitioned monthly on notification_id (UUIDv7), with the
 *    lease / next-retry column used by the recovery job. Existing rows are copied over.
 */
final class Version20261129000000 extends AbstractMigration
{
    private const string FIRST_MONTH = '2026-11-01';
    private const int MONTHS_AHEAD = 3;

    public function getDescription(): string
    {
        return 'v0.3: delivery lanes, subscription expiry, partitioned delivery log with retry/recovery columns';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE notifications ADD category VARCHAR(16) DEFAULT 'transactional' NOT NULL");
        $this->addSql('ALTER TABLE notifications ALTER category DROP DEFAULT');

        $this->addSql('ALTER TABLE subscriptions ADD expired_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE subscriptions ADD expiry_reason VARCHAR(200) DEFAULT NULL');

        $this->addSql('ALTER TABLE deliveries RENAME TO deliveries_v02');
        $this->addSql('ALTER INDEX uniq_deliveries_notification_subscription RENAME TO uniq_deliveries_v02_notification_subscription');

        // The primary key must contain the partition key; Doctrine still addresses rows by `id`,
        // which idx_deliveries_id serves (one cheap probe per monthly partition, ~4 with 90-day retention).
        $this->addSql(<<<'SQL'
            CREATE TABLE deliveries (
                id UUID NOT NULL,
                client_app_id UUID NOT NULL,
                notification_id UUID NOT NULL,
                subscription_id UUID NOT NULL,
                channel VARCHAR(16) NOT NULL,
                status VARCHAR(16) NOT NULL,
                attempts SMALLINT NOT NULL,
                provider_status SMALLINT DEFAULT NULL,
                failure_kind VARCHAR(16) DEFAULT NULL,
                error VARCHAR(500) DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                last_attempt_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                due_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                sent_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                failed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                PRIMARY KEY (notification_id, id)
            ) PARTITION BY RANGE (notification_id)
            SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_deliveries_notification_subscription ON deliveries (notification_id, subscription_id)');
        $this->addSql('CREATE INDEX idx_deliveries_id ON deliveries (id)');
        $this->addSql("CREATE INDEX idx_deliveries_recovery ON deliveries (due_at) WHERE status IN ('sending', 'retrying')");

        $month = new \DateTimeImmutable(self::FIRST_MONTH.' 00:00:00 UTC');
        $last = (new \DateTimeImmutable('first day of this month 00:00:00 UTC'))->modify(\sprintf('+%d months', self::MONTHS_AHEAD));
        while ($month <= $last) {
            foreach (DeliveryPartitions::createStatements($month) as $sql) {
                $this->addSql($sql);
            }
            $month = $month->modify('+1 month');
        }
        // Safety net for IDs outside every range (should stay empty: the daily job creates months ahead).
        $this->addSql('CREATE TABLE deliveries_default PARTITION OF deliveries DEFAULT');

        $this->addSql(<<<'SQL'
            INSERT INTO deliveries (id, client_app_id, notification_id, subscription_id, channel, status, attempts,
                                    provider_status, failure_kind, error, created_at, last_attempt_at, due_at, sent_at, failed_at)
            SELECT id, client_app_id, notification_id, subscription_id, channel, status, attempts,
                   provider_status, failure_kind, error, created_at, created_at,
                   CASE WHEN status = 'sending' THEN created_at + INTERVAL '300 seconds' END,
                   sent_at, failed_at
            FROM deliveries_v02
            SQL);
        $this->addSql('DROP TABLE deliveries_v02');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Un-partitioning the delivery log is not supported; restore from backup instead.');
    }
}
