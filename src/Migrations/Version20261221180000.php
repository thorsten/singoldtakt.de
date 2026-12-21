<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Collector tables: stops, fetch_log, raw_changes (docs/PLAN.md, phase 1).
 */
final class Version20261221180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the collector tables stops, fetch_log and raw_changes';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform,
            'Migrations are written for MariaDB.',
        );
        $this->addSql('CREATE TABLE fetch_log (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, fetched_at DATETIME NOT NULL, endpoint VARCHAR(60) NOT NULL, http_status SMALLINT NOT NULL, stops INT NOT NULL, bytes INT NOT NULL, INDEX idx_fetch_log_time (fetched_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE raw_changes (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, body_gz LONGBLOB NOT NULL, fetched_at DATETIME NOT NULL, eva VARCHAR(12) NOT NULL, endpoint VARCHAR(60) NOT NULL, INDEX idx_raw_changes_time (fetched_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE stops (eva VARCHAR(12) NOT NULL, train_type VARCHAR(12) DEFAULT NULL, train_number VARCHAR(12) DEFAULT NULL, train_owner VARCHAR(12) DEFAULT NULL, line VARCHAR(12) DEFAULT NULL, origin VARCHAR(80) DEFAULT NULL, destination VARCHAR(80) DEFAULT NULL, platform_planned VARCHAR(8) DEFAULT NULL, platform_changed VARCHAR(8) DEFAULT NULL, arr_planned DATETIME DEFAULT NULL, arr_changed DATETIME DEFAULT NULL, arr_status CHAR(1) DEFAULT NULL, arr_time_type VARCHAR(8) DEFAULT NULL, dep_planned DATETIME DEFAULT NULL, dep_changed DATETIME DEFAULT NULL, dep_status CHAR(1) DEFAULT NULL, dep_time_type VARCHAR(8) DEFAULT NULL, first_seen DATETIME NOT NULL, updated_at DATETIME NOT NULL, id VARCHAR(128) NOT NULL, INDEX idx_stops_dep (eva, dep_planned), INDEX idx_stops_arr (eva, arr_planned), INDEX idx_stops_train (train_type, train_number), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE fetch_log');
        $this->addSql('DROP TABLE raw_changes');
        $this->addSql('DROP TABLE stops');
    }
}
