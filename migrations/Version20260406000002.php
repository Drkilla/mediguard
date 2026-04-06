<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Extension PostgreSQL unaccent pour la normalisation des lookups d'interactions.
 *
 * La BDPM stocke les DCI avec accents (DOMPERIDONE), le Thesaurus ANSM
 * les stocke parfois sans. L'extension unaccent permet des comparaisons
 * insensibles aux diacritiques cote SQL.
 */
final class Version20260406000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add PostgreSQL unaccent extension for diacritics-insensitive substance lookup';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE EXTENSION IF NOT EXISTS unaccent');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP EXTENSION IF EXISTS unaccent');
    }
}
