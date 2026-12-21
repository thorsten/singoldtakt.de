<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Evaluation tables trains, trips and train_stats (docs/PLAN.md, phase 3).
 */
final class Version20261222090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the evaluation tables trains, trips and train_stats';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform,
            'Migrations are written for MariaDB.',
        );
        $this->addSql('CREATE TABLE trains (id INT UNSIGNED AUTO_INCREMENT NOT NULL, local_time CHAR(5) NOT NULL, destination VARCHAR(80) DEFAULT NULL, numbers JSON NOT NULL, first_seen DATETIME NOT NULL, last_seen DATETIME NOT NULL, train_type VARCHAR(12) NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE trips (id INT UNSIGNED AUTO_INCREMENT NOT NULL, planned DATETIME NOT NULL, local_date DATE NOT NULL, local_month CHAR(7) NOT NULL, local_time CHAR(5) NOT NULL, weekday SMALLINT NOT NULL, hour SMALLINT NOT NULL, train_type VARCHAR(12) NOT NULL, destination VARCHAR(80) DEFAULT NULL, direction VARCHAR(8) NOT NULL, numbers VARCHAR(120) NOT NULL, delay_min SMALLINT NOT NULL, canceled TINYINT NOT NULL, problem TINYINT NOT NULL, parts SMALLINT NOT NULL, source VARCHAR(8) NOT NULL, train_id INT UNSIGNED NOT NULL, INDEX idx_trips_date (local_date), INDEX idx_trips_train (train_id, planned), INDEX IDX_AA7370DA23BCD4D0 (train_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE train_stats (id INT UNSIGNED AUTO_INCREMENT NOT NULL, dimension VARCHAR(16) NOT NULL, bucket VARCHAR(32) NOT NULL, trips INT NOT NULL, problems INT NOT NULL, canceled INT NOT NULL, train_id INT UNSIGNED DEFAULT NULL, INDEX idx_train_stats_dimension (dimension, bucket), UNIQUE INDEX uniq_train_stats (train_id, dimension, bucket), INDEX IDX_E448F66223BCD4D0 (train_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE train_stats ADD CONSTRAINT FK_E448F66223BCD4D0 FOREIGN KEY (train_id) REFERENCES trains (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE trips ADD CONSTRAINT FK_AA7370DA23BCD4D0 FOREIGN KEY (train_id) REFERENCES trains (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE train_stats');
        $this->addSql('DROP TABLE trips');
        $this->addSql('DROP TABLE trains');
    }
}
