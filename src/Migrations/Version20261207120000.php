<?php

declare(strict_types=1);

/*
 * This file is part of the CleverAge/UiProcessBundle package.
 *
 * Copyright (c) Clever-Age
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace CleverAge\UiProcessBundle\Migrations;

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Make log_record.id a BIGINT: the maximum of an INT (2 147 483 647) is reached by applications logging a lot, the
 * ids are not reused after a purge. The table is rewritten.
 */
final class Version20261207120000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Make log_record.id a BIGINT';
    }

    public function up(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform();
        if ($platform instanceof MariaDBPlatform || $platform instanceof MySQLPlatform) {
            $this->addSql('ALTER TABLE log_record MODIFY id BIGINT AUTO_INCREMENT NOT NULL');
        }
        if ($platform instanceof PostgreSQLPlatform) {
            $this->addSql('ALTER TABLE log_record ALTER id TYPE BIGINT');
            // The sequence of an identity column follows the type of the column, not the one of a serial column, nor
            // the sequence not attached to the column of the SEQUENCE strategy (a table created by
            // doctrine:schema:update with DBAL 3)
            $this->addSql($this->alterSequenceSql('BIGINT'));
        }
    }

    /**
     * Fails (or, on MySQL without a strict SQL mode, truncates the ids) once an id over the maximum of an INT was
     * generated.
     */
    #[\Override]
    public function down(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform();
        if ($platform instanceof MariaDBPlatform || $platform instanceof MySQLPlatform) {
            $this->addSql('ALTER TABLE log_record MODIFY id INT AUTO_INCREMENT NOT NULL');
        }
        if ($platform instanceof PostgreSQLPlatform) {
            $this->addSql($this->alterSequenceSql('INTEGER'));
            $this->addSql('ALTER TABLE log_record ALTER id TYPE INT');
        }
    }

    private function alterSequenceSql(string $type): string
    {
        return "DO \$\$ BEGIN EXECUTE format('ALTER SEQUENCE %s AS {$type}', COALESCE(pg_get_serial_sequence('log_record', 'id'), 'log_record_id_seq')); END \$\$";
    }
}
