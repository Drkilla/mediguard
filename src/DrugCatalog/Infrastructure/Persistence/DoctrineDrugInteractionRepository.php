<?php

declare(strict_types=1);

namespace App\DrugCatalog\Infrastructure\Persistence;

use App\DrugCatalog\Domain\Model\DrugInteraction;
use App\DrugCatalog\Domain\Model\Severity;
use App\DrugCatalog\Domain\Port\DrugInteractionRepositoryInterface;
use App\SharedKernel\Domain\SubstanceNormalizer;
use Doctrine\DBAL\Connection;

/**
 * Adapter Doctrine DBAL pour la lecture du read model "drug_interactions".
 *
 * L'ecriture (import du Thesaurus ANSM) sera introduite au Cycle 3.
 */
final readonly class DoctrineDrugInteractionRepository implements DrugInteractionRepositoryInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function save(DrugInteraction $interaction): void
    {
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO drug_interactions
                    (substance_a, substance_b, severity, clinical_risk, mechanism, recommendation)
                VALUES
                    (:substance_a, :substance_b, :severity, :clinical_risk, :mechanism, :recommendation)
                ON CONFLICT ON CONSTRAINT uniq_di_pair DO UPDATE SET
                    severity       = EXCLUDED.severity,
                    clinical_risk  = EXCLUDED.clinical_risk,
                    mechanism      = EXCLUDED.mechanism,
                    recommendation = EXCLUDED.recommendation
            SQL,
            [
                'substance_a' => SubstanceNormalizer::normalize($interaction->substanceA),
                'substance_b' => SubstanceNormalizer::normalize($interaction->substanceB),
                'severity' => $interaction->severity->value,
                'clinical_risk' => $interaction->clinicalRisk,
                'mechanism' => $interaction->mechanism,
                'recommendation' => $interaction->recommendation,
            ],
        );
    }

    public function findBySubstances(string $substanceA, string $substanceB): ?DrugInteraction
    {
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT * FROM drug_interactions
                WHERE (upper(unaccent(substance_a)) = :a AND upper(unaccent(substance_b)) = :b)
                   OR (upper(unaccent(substance_a)) = :b AND upper(unaccent(substance_b)) = :a)
                LIMIT 1
            SQL,
            ['a' => SubstanceNormalizer::normalize($substanceA), 'b' => SubstanceNormalizer::normalize($substanceB)],
        );

        if (false === $row) {
            return null;
        }

        return $this->hydrate($row);
    }

    public function findBySubstance(string $substance): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT * FROM drug_interactions
                WHERE upper(unaccent(substance_a)) = :s OR upper(unaccent(substance_b)) = :s
                ORDER BY severity, substance_a, substance_b
            SQL,
            ['s' => SubstanceNormalizer::normalize($substance)],
        );

        return array_map($this->hydrate(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): DrugInteraction
    {
        \assert(\is_int($row['id']) || \is_string($row['id']));
        \assert(\is_string($row['substance_a']));
        \assert(\is_string($row['substance_b']));
        \assert(\is_string($row['severity']));
        \assert(\is_string($row['clinical_risk']));
        \assert(\is_string($row['recommendation']));

        $mechanism = $row['mechanism'];
        \assert(null === $mechanism || \is_string($mechanism));

        return new DrugInteraction(
            id: (int) $row['id'],
            substanceA: $row['substance_a'],
            substanceB: $row['substance_b'],
            severity: Severity::from($row['severity']),
            clinicalRisk: $row['clinical_risk'],
            mechanism: $mechanism,
            recommendation: $row['recommendation'],
        );
    }
}
