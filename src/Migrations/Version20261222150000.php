<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Origin of archive rows at Augsburg Hbf (docs/DECISIONS.md, "Anschluss: Rückblick aus dem Archiv").
 */
final class Version20261222150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add origin to archive_stops';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform,
            'Migrations are written for MariaDB.',
        );
        $this->addSql('ALTER TABLE archive_stops ADD origin VARCHAR(80) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE archive_stops DROP origin');
    }
}
