<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261124000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'v0.2: notifications, deliveries, Messenger outbox/failed queue table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE notifications (
                id UUID NOT NULL,
                client_app_id UUID NOT NULL,
                user_id VARCHAR(191) NOT NULL,
                type VARCHAR(64) NOT NULL,
                title VARCHAR(120) NOT NULL,
                body TEXT NOT NULL,
                url VARCHAR(2048) DEFAULT NULL,
                tag VARCHAR(32) DEFAULT NULL,
                data JSONB NOT NULL,
                ttl_seconds INT NOT NULL,
                urgency VARCHAR(10) NOT NULL,
                idempotency_key VARCHAR(255) DEFAULT NULL,
                request_fingerprint VARCHAR(64) NOT NULL,
                status VARCHAR(16) NOT NULL,
                device_count INT DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                dispatched_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_notifications_app_idempotency_key ON notifications (client_app_id, idempotency_key)');
        $this->addSql('CREATE INDEX idx_notifications_app_user_created ON notifications (client_app_id, user_id, created_at)');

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
                sent_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                failed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_deliveries_notification_subscription ON deliveries (notification_id, subscription_id)');

        // Symfony Messenger Doctrine transport: holds the "fanout" outbox and the "failed" queue.
        // Created here (auto_setup=false) so the app never needs DDL rights at runtime.
        $this->addSql(<<<'SQL'
            CREATE TABLE messenger_messages (
                id BIGSERIAL NOT NULL,
                body TEXT NOT NULL,
                headers TEXT NOT NULL,
                queue_name VARCHAR(190) NOT NULL,
                created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                available_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                delivered_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_messenger_messages_poll ON messenger_messages (queue_name, available_at, delivered_at, id)');

        // LISTEN/NOTIFY: workers wake up immediately on insert instead of polling.
        $this->addSql(<<<'SQL'
            CREATE OR REPLACE FUNCTION notify_messenger_messages() RETURNS TRIGGER AS $$
                BEGIN
                    PERFORM pg_notify('messenger_messages', NEW.queue_name::text);
                    RETURN NEW;
                END;
            $$ LANGUAGE plpgsql
            SQL);
        $this->addSql('CREATE TRIGGER notify_trigger AFTER INSERT OR UPDATE ON messenger_messages FOR EACH ROW EXECUTE PROCEDURE notify_messenger_messages()');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE messenger_messages');
        $this->addSql('DROP FUNCTION IF EXISTS notify_messenger_messages()');
        $this->addSql('DROP TABLE deliveries');
        $this->addSql('DROP TABLE notifications');
    }
}
