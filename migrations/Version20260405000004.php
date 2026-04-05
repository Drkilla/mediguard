<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ajout de la colonne normalized_substances a la table drugs.
 *
 * Permet de stocker les DCI normalisees (WARFARINE, AMIODARONE) separement
 * des formes salines BDPM (WARFARINE SODIQUE, CHLORHYDRATE D'AMIODARONE).
 *
 * Utilise par InteractionAnalysis pour matcher les interactions du Thesaurus
 * ANSM qui sont indexees par DCI simplifiee.
 */
final class Version20260405000004 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add normalized_substances JSONB column to drugs table (DCI lookup for ANSM thesaurus)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE drugs ADD COLUMN normalized_substances JSONB NOT NULL DEFAULT '[]'::jsonb
        SQL);

        $this->addSql(<<<'SQL'
            CREATE INDEX idx_drugs_normalized_substances ON drugs USING GIN (normalized_substances)
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_drugs_normalized_substances');
        $this->addSql('ALTER TABLE drugs DROP COLUMN IF EXISTS normalized_substances');
    }
}
