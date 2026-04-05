<?php

declare(strict_types=1);

namespace App\DrugCatalog\Infrastructure\Persistence;

use App\DrugCatalog\Domain\Model\Drug;
use App\DrugCatalog\Domain\Model\MarketingStatus;
use App\DrugCatalog\Domain\Port\DrugRepositoryInterface;
use App\SharedKernel\Domain\ActiveSubstance;
use App\SharedKernel\Domain\CISCode;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Adapter Doctrine DBAL pour la lecture/ecriture du read model "drugs".
 *
 * Pas d'ORM : le mapping est explicite (hydratation manuelle row -> Drug).
 * L'upsert repose sur ON CONFLICT (cis_code) DO UPDATE pour rendre
 * les re-imports idempotents.
 */
final readonly class DoctrineDrugRepository implements DrugRepositoryInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function save(Drug $drug): void
    {
        $substances = array_map(
            static fn (ActiveSubstance $s): string => $s->name(),
            $drug->activeSubstances,
        );
        $normalizedSubstances = array_map(
            static fn (ActiveSubstance $s): string => $s->name(),
            $drug->normalizedSubstances,
        );

        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO drugs (
                    cis_code, denomination, active_substances, normalized_substances, atc_code,
                    administration_routes, marketing_status, updated_at
                ) VALUES (
                    :cis, :denomination, :substances::jsonb, :normalized::jsonb, :atc,
                    :routes::jsonb, :status, :updated_at
                )
                ON CONFLICT (cis_code) DO UPDATE SET
                    denomination = EXCLUDED.denomination,
                    active_substances = EXCLUDED.active_substances,
                    normalized_substances = EXCLUDED.normalized_substances,
                    atc_code = EXCLUDED.atc_code,
                    administration_routes = EXCLUDED.administration_routes,
                    marketing_status = EXCLUDED.marketing_status,
                    updated_at = EXCLUDED.updated_at
            SQL,
            [
                'cis' => $drug->cisCode->toString(),
                'denomination' => $drug->denomination,
                'substances' => json_encode($substances, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'normalized' => json_encode($normalizedSubstances, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'atc' => $drug->atcCode,
                'routes' => json_encode($drug->administrationRoutes, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'status' => $drug->marketingStatus->value,
                'updated_at' => $drug->updatedAt->format('Y-m-d H:i:sP'),
            ],
        );
    }

    public function findByCIS(CISCode $cisCode): ?Drug
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM drugs WHERE cis_code = :cis',
            ['cis' => $cisCode->toString()],
        );

        if (false === $row) {
            return null;
        }

        return $this->hydrate($row);
    }

    public function searchByName(string $query, int $limit = 20): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM drugs WHERE denomination ILIKE :q ORDER BY denomination LIMIT :limit',
            ['q' => '%'.$query.'%', 'limit' => $limit],
            ['q' => ParameterType::STRING, 'limit' => ParameterType::INTEGER],
        );

        return array_map($this->hydrate(...), $rows);
    }

    public function findBySubstance(ActiveSubstance $substance): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT * FROM drugs
                WHERE active_substances @> :needle::jsonb
                ORDER BY denomination
            SQL,
            ['needle' => json_encode([$substance->name()], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)],
        );

        return array_map($this->hydrate(...), $rows);
    }

    public function findByNormalizedSubstance(ActiveSubstance $substance): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT * FROM drugs
                WHERE normalized_substances @> :needle::jsonb
                ORDER BY denomination
            SQL,
            ['needle' => json_encode([$substance->name()], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)],
        );

        return array_map($this->hydrate(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): Drug
    {
        \assert(\is_string($row['cis_code']));
        \assert(\is_string($row['denomination']));
        \assert(\is_string($row['active_substances']));
        \assert(\is_string($row['normalized_substances']));
        \assert(\is_string($row['marketing_status']));
        \assert(\is_string($row['updated_at']));

        /** @var list<string> $substances */
        $substances = json_decode($row['active_substances'], true, 512, \JSON_THROW_ON_ERROR);
        /** @var list<string> $normalizedSubstances */
        $normalizedSubstances = json_decode($row['normalized_substances'], true, 512, \JSON_THROW_ON_ERROR);

        $routes = [];
        if (null !== $row['administration_routes']) {
            \assert(\is_string($row['administration_routes']));
            /** @var list<string> $routes */
            $routes = json_decode($row['administration_routes'], true, 512, \JSON_THROW_ON_ERROR);
        }

        $atc = $row['atc_code'];
        \assert(null === $atc || \is_string($atc));

        return new Drug(
            cisCode: CISCode::fromString($row['cis_code']),
            denomination: $row['denomination'],
            activeSubstances: array_map(ActiveSubstance::fromString(...), $substances),
            normalizedSubstances: array_map(ActiveSubstance::fromString(...), $normalizedSubstances),
            atcCode: $atc,
            administrationRoutes: $routes,
            marketingStatus: MarketingStatus::from($row['marketing_status']),
            updatedAt: new \DateTimeImmutable($row['updated_at']),
        );
    }
}
