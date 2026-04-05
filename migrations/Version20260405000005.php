<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Table de mapping classe therapeutique -> substance active.
 *
 * Le Thesaurus ANSM utilise des classes (ANTIVITAMINES K, ANTAGONISTES DES
 * RECEPTEURS DE L'ANGIOTENSINE II, ...) comme protagonistes d'interaction.
 * Les substances individuelles (warfarine, candesartan) apparaissent entre
 * parentheses sous chaque classe dans le PDF.
 *
 * Cette table materialise le mapping inverse : etant donne une DCI (WARFARINE),
 * retrouver toutes les classes auxquelles elle appartient, pour pouvoir
 * resoudre les interactions indexees par classe therapeutique.
 */
final class Version20260405000005 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create therapeutic_class_members (class -> substance mapping for ANSM thesaurus)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE therapeutic_class_members (
                id           BIGSERIAL PRIMARY KEY,
                class_name   VARCHAR(255) NOT NULL,
                substance    VARCHAR(255) NOT NULL,
                CONSTRAINT uniq_tcm_pair UNIQUE (class_name, substance)
            )
        SQL);

        $this->addSql(<<<'SQL'
            CREATE INDEX idx_tcm_substance ON therapeutic_class_members (substance)
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS therapeutic_class_members');
    }
}
