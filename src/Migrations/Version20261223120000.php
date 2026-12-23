<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * When a departure board last carried a train, for collectedAt in /api/board (docs/DECISIONS.md, "Alter der
 * Abfahrten"). Existing rows stay empty: the time is not known for them.
 */
final class Version20261223120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add dep_seen_at to stops';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform,
            'Migrations are written for MariaDB.',
        );
        $this->addSql('ALTER TABLE stops ADD dep_seen_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stops DROP dep_seen_at');
    }
}
