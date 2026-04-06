<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Fix unique constraint on event_store to include aggregate_type.
 *
 * Deux Aggregates peuvent partager le meme aggregate_id (ex: PatientTherapeuticRecord
 * et PatientInteractionReport utilisent tous deux PatientId). L'ancien index
 * (aggregate_id, event_version) empechait cette coexistence.
 */
final class Version20260406000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Include aggregate_type in event_store unique constraint';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_aggregate_version');
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX uniq_aggregate_type_version
                ON event_store (aggregate_id, aggregate_type, event_version)
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_aggregate_type_version');
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX uniq_aggregate_version
                ON event_store (aggregate_id, event_version)
        SQL);
    }
}
