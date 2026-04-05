<?php

declare(strict_types=1);

namespace App\DrugCatalog\Infrastructure\Persistence;

use App\DrugCatalog\Domain\Model\TherapeuticClassMember;
use App\DrugCatalog\Domain\Port\TherapeuticClassRepositoryInterface;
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
                'class_name' => mb_strtoupper(trim($member->className), 'UTF-8'),
                'substance' => mb_strtoupper(trim($member->substance), 'UTF-8'),
            ],
        );
    }

    public function findClassesForSubstance(string $substance): array
    {
        /** @var list<string> $rows */
        $rows = $this->connection->fetchFirstColumn(
            <<<'SQL'
                SELECT class_name FROM therapeutic_class_members
                WHERE substance = :s
                ORDER BY class_name
            SQL,
            ['s' => mb_strtoupper(trim($substance), 'UTF-8')],
        );

        return $rows;
    }

    public function findSubstancesForClass(string $className): array
    {
        /** @var list<string> $rows */
        $rows = $this->connection->fetchFirstColumn(
            <<<'SQL'
                SELECT substance FROM therapeutic_class_members
                WHERE class_name = :c
                ORDER BY substance
            SQL,
            ['c' => mb_strtoupper(trim($className), 'UTF-8')],
        );

        return $rows;
    }
}
