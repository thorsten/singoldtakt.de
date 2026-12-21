<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Archive table archive_stops (docs/PLAN.md, phase 2).
 */
final class Version20261221200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the archive table archive_stops';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform,
            'Migrations are written for MariaDB.',
        );
        $this->addSql('CREATE TABLE archive_stops (eva VARCHAR(12) NOT NULL, train_type VARCHAR(12) DEFAULT NULL, train_number VARCHAR(12) DEFAULT NULL, line VARCHAR(12) DEFAULT NULL, destination VARCHAR(80) DEFAULT NULL, arr_planned DATETIME DEFAULT NULL, arr_changed DATETIME DEFAULT NULL, arr_canceled TINYINT NOT NULL, dep_planned DATETIME DEFAULT NULL, dep_changed DATETIME DEFAULT NULL, dep_canceled TINYINT NOT NULL, delay_min INT DEFAULT NULL, additional TINYINT NOT NULL, replacement TINYINT NOT NULL, imported_at DATETIME NOT NULL, id VARCHAR(64) NOT NULL, INDEX idx_archive_stops_dep (eva, dep_planned), INDEX idx_archive_stops_arr (eva, arr_planned), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE archive_stops');
    }
}
