<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creation de la table event_store pour l'Event Sourcing.
 *
 * Table append-only. Concurrence optimiste garantie par
 * l'index unique (aggregate_id, event_version).
 */
final class Version20260405000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create event_store table for Event Sourcing persistence';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE event_store (
                id BIGSERIAL NOT NULL,
                aggregate_id UUID NOT NULL,
                aggregate_type VARCHAR(255) NOT NULL,
                event_name VARCHAR(255) NOT NULL,
                event_payload JSONB NOT NULL,
                event_version INT NOT NULL,
                occurred_on TIMESTAMP(6) WITH TIME ZONE NOT NULL,
                recorded_on TIMESTAMP(6) WITH TIME ZONE NOT NULL DEFAULT NOW(),
                PRIMARY KEY (id)
            )
        SQL);

        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX uniq_aggregate_version
                ON event_store (aggregate_id, event_version)
        SQL);

        $this->addSql(<<<'SQL'
            CREATE INDEX idx_aggregate_type
                ON event_store (aggregate_type)
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE event_store');
    }
}
