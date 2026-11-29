<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261123000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'v0.1: client apps (tenants) and push subscriptions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE client_apps (
                id UUID NOT NULL,
                name VARCHAR(100) NOT NULL,
                api_key_hash VARCHAR(64) NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_client_apps_api_key_hash ON client_apps (api_key_hash)');

        $this->addSql(<<<'SQL'
            CREATE TABLE subscriptions (
                id UUID NOT NULL,
                client_app_id UUID NOT NULL,
                user_id VARCHAR(191) NOT NULL,
                channel VARCHAR(16) NOT NULL,
                address TEXT NOT NULL,
                address_fingerprint VARCHAR(64) NOT NULL,
                credentials JSONB DEFAULT NULL,
                user_agent VARCHAR(512) DEFAULT NULL,
                status VARCHAR(16) NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                last_seen_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                revoked_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_subscriptions_app_fingerprint ON subscriptions (client_app_id, address_fingerprint)');
        $this->addSql("CREATE INDEX idx_subscriptions_active_user ON subscriptions (client_app_id, user_id, last_seen_at) WHERE status = 'active'");

        // No FK from subscriptions to client_apps on purpose: modules own their tables and may be
        // split into separate databases later. Tenant consistency is enforced by the API layer.
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE subscriptions');
        $this->addSql('DROP TABLE client_apps');
    }
}
