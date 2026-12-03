<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'v1.0: per-client-app FCM service account (encrypted)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE client_apps ADD fcm_service_account TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE client_apps DROP fcm_service_account');
    }
}
