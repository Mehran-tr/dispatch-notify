<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'v0.4: user preferences, notification scheduling/deferral/suppression, per-app signing secret and VAPID keys';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE user_preferences (
                id UUID NOT NULL,
                client_app_id UUID NOT NULL,
                user_id VARCHAR(191) NOT NULL,
                timezone VARCHAR(64) NOT NULL,
                quiet_start VARCHAR(5) DEFAULT NULL,
                quiet_end VARCHAR(5) DEFAULT NULL,
                muted_types JSONB NOT NULL,
                muted_categories JSONB NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_user_preferences_app_user ON user_preferences (client_app_id, user_id)');

        $this->addSql('ALTER TABLE notifications ADD send_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE notifications ADD deferred_until TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE notifications ADD suppression_reason VARCHAR(300) DEFAULT NULL');
        $this->addSql('ALTER TABLE notifications ADD closed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');

        // Existing apps keep working: no signing secret (signatures optional), deployment-wide VAPID keys.
        $this->addSql('ALTER TABLE client_apps ADD signing_secret TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE client_apps ADD require_signed_requests BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE client_apps ALTER require_signed_requests DROP DEFAULT');
        $this->addSql('ALTER TABLE client_apps ADD vapid_public_key VARCHAR(100) DEFAULT NULL');
        $this->addSql('ALTER TABLE client_apps ADD vapid_private_key TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE client_apps DROP signing_secret, DROP require_signed_requests, DROP vapid_public_key, DROP vapid_private_key');
        $this->addSql('ALTER TABLE notifications DROP send_at, DROP deferred_until, DROP suppression_reason, DROP closed_at');
        $this->addSql('DROP TABLE user_preferences');
    }
}
