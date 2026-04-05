<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creation des tables read-model du Drug Catalog.
 *
 * Contexte supporting : pas d'Event Sourcing. Les donnees sont
 * alimentees par import batch depuis la BDPM/ANSM (Cycle 3) et
 * le Thesaurus ANSM des interactions medicamenteuses.
 *
 * Tables :
 *   - drugs : specialites pharmaceutiques (CIS + denomination + substances)
 *   - drug_interactions : couples substance/classe + severite + conduite
 */
final class Version20260405000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create Drug Catalog read-model tables: drugs and drug_interactions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE drugs (
                cis_code VARCHAR(8) NOT NULL,
                denomination TEXT NOT NULL,
                active_substances JSONB NOT NULL,
                atc_code VARCHAR(7) DEFAULT NULL,
                administration_routes JSONB DEFAULT NULL,
                marketing_status VARCHAR(50) NOT NULL,
                updated_at TIMESTAMP(6) WITH TIME ZONE NOT NULL,
                PRIMARY KEY (cis_code)
            )
        SQL);

        $this->addSql('CREATE INDEX idx_drugs_denomination ON drugs (denomination)');

        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN drugs.updated_at IS '(DC2Type:datetimetz_immutable)'
        SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE drug_interactions (
                id BIGSERIAL NOT NULL,
                substance_a VARCHAR(255) NOT NULL,
                substance_b VARCHAR(255) NOT NULL,
                severity VARCHAR(4) NOT NULL,
                clinical_risk TEXT NOT NULL,
                mechanism TEXT DEFAULT NULL,
                recommendation TEXT NOT NULL,
                PRIMARY KEY (id),
                CONSTRAINT uniq_di_pair UNIQUE (substance_a, substance_b),
                CONSTRAINT ck_di_severity CHECK (severity IN ('CI','AD','PE','APEC'))
            )
        SQL);

        $this->addSql('CREATE INDEX idx_di_substance_a ON drug_interactions (substance_a)');
        $this->addSql('CREATE INDEX idx_di_substance_b ON drug_interactions (substance_b)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS drug_interactions');
        $this->addSql('DROP TABLE IF EXISTS drugs');
    }
}
