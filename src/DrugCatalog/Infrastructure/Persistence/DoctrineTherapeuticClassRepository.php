<?php

declare(strict_types=1);

namespace App\DrugCatalog\Infrastructure\Persistence;

use App\DrugCatalog\Domain\Model\TherapeuticClassMember;
use App\DrugCatalog\Domain\Port\TherapeuticClassRepositoryInterface;
use App\SharedKernel\Domain\SubstanceNormalizer;
use Doctrine\DBAL\Connection;

/**
 * Adapter Doctrine DBAL pour le read model "therapeutic_class_members".
 *
 * Les champs sont normalises (uppercase + trim) en ecriture pour garantir
 * la coherence des lookups avec les substances normalisees du catalogue
 * et les interactions du Thesaurus ANSM (DoctrineDrugInteractionRepository
 * applique la meme normalisation).
 */
final readonly class DoctrineTherapeuticClassRepository implements TherapeuticClassRepositoryInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function save(TherapeuticClassMember $member): void
    {
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO therapeutic_class_members (class_name, substance)
                VALUES (:class_name, :substance)
                ON CONFLICT ON CONSTRAINT uniq_tcm_pair DO NOTHING
            SQL,
            [
                'class_name' => SubstanceNormalizer::normalize($member->className),
                'substance' => SubstanceNormalizer::normalize($member->substance),
            ],
        );
    }

    public function findClassesForSubstance(string $substance): array
    {
        /** @var list<string> $rows */
        $rows = $this->connection->fetchFirstColumn(
            <<<'SQL'
                SELECT class_name FROM therapeutic_class_members
                WHERE upper(unaccent(substance)) = :s
                ORDER BY class_name
            SQL,
            ['s' => SubstanceNormalizer::normalize($substance)],
        );

        return $rows;
    }

    public function findSubstancesForClass(string $className): array
    {
        /** @var list<string> $rows */
        $rows = $this->connection->fetchFirstColumn(
            <<<'SQL'
                SELECT substance FROM therapeutic_class_members
                WHERE upper(unaccent(class_name)) = :c
                ORDER BY substance
            SQL,
            ['c' => SubstanceNormalizer::normalize($className)],
        );

        return $rows;
    }
}
