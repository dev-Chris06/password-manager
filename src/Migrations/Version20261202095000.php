<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202095000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Set the vault entry version default for Doctrine optimistic locking.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE vault_entry ALTER version SET DEFAULT 1');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE vault_entry ALTER version DROP DEFAULT');
    }
}
