<?php

declare(strict_types=1);

namespace App\DrugCatalog\Infrastructure\Import;

use App\DrugCatalog\Domain\Model\Drug;
use App\DrugCatalog\Domain\Model\MarketingStatus;
use App\SharedKernel\Domain\ActiveSubstance;
use App\SharedKernel\Domain\CISCode;

/**
 * Parser des fichiers BDPM (base-donnees-publique.medicaments.gouv.fr).
 *
 * Format : TSV (tab-separated), ISO-8859-15, sans header.
 *
 * Deux fichiers sont necessaires :
 *   - CIS_bdpm.txt       : specialites (CIS, denomination, forme, voies, statut AMM, ...)
 *   - CIS_COMPO_bdpm.txt : compositions (CIS, substance, dosage, nature SA/FT, ...)
 *
 * Strategie :
 *   1. Charger CIS_COMPO en memoire (index CIS -> list<substances>) en filtrant nature=SA
 *   2. Streamer CIS_bdpm ligne a ligne via yield pour ne pas charger 15k lignes
 */
final readonly class BdpmTsvParser
{
    private const string SOURCE_ENCODING = 'ISO-8859-15';
    private const string COMPONENT_NATURE_ACTIVE_SUBSTANCE = 'SA';

    // Colonnes CIS_bdpm.txt (0-indexed)
    private const int CIS_COL_CODE = 0;
    private const int CIS_COL_DENOMINATION = 1;
    private const int CIS_COL_ROUTES = 3;
    private const int CIS_COL_MARKETING_STATUS = 4;

    // Colonnes CIS_COMPO_bdpm.txt (0-indexed)
    private const int COMPO_COL_CIS = 0;
    private const int COMPO_COL_SUBSTANCE_NAME = 3;
    private const int COMPO_COL_NATURE = 6;

    /**
     * Parse les deux fichiers et yield les Drug un par un.
     *
     * @return \Generator<int, Drug>
     *
     * @throws \RuntimeException si un fichier est illisible
     */
    public function parse(string $cisFilePath, string $compoFilePath): \Generator
    {
        $substancesByCis = $this->indexSubstancesByCis($compoFilePath);
        $now = new \DateTimeImmutable();

        $handle = @fopen($cisFilePath, 'r');
        if (false === $handle) {
            throw new \RuntimeException(sprintf('Impossible d\'ouvrir le fichier CIS : %s', $cisFilePath));
        }

        try {
            while (false !== ($line = fgets($handle))) {
                $line = $this->toUtf8($line);
                $columns = explode("\t", rtrim($line, "\r\n"));

                if (\count($columns) < 5) {
                    continue;
                }

                $cisValue = trim($columns[self::CIS_COL_CODE]);
                if (!preg_match('/^\d{8}$/', $cisValue)) {
                    continue;
                }

                $substanceNames = $substancesByCis[$cisValue] ?? [];
                if ([] === $substanceNames) {
                    // Une specialite sans substance active n'est pas exploitable
                    continue;
                }

                $marketingStatus = MarketingStatus::tryFrom(trim($columns[self::CIS_COL_MARKETING_STATUS]));
                if (null === $marketingStatus) {
                    continue;
                }

                $routes = array_values(array_filter(array_map(
                    static fn (string $r): string => trim($r),
                    explode(';', $columns[self::CIS_COL_ROUTES]),
                ), static fn (string $r): bool => '' !== $r));

                yield new Drug(
                    cisCode: CISCode::fromString($cisValue),
                    denomination: trim($columns[self::CIS_COL_DENOMINATION]),
                    activeSubstances: array_map(
                        ActiveSubstance::fromString(...),
                        $substanceNames,
                    ),
                    atcCode: null,
                    administrationRoutes: $routes,
                    marketingStatus: $marketingStatus,
                    updatedAt: $now,
                );
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return array<string, list<string>> index CIS -> liste deduplicated de substances actives
     */
    private function indexSubstancesByCis(string $compoFilePath): array
    {
        $handle = @fopen($compoFilePath, 'r');
        if (false === $handle) {
            throw new \RuntimeException(sprintf('Impossible d\'ouvrir le fichier COMPO : %s', $compoFilePath));
        }

        /** @var array<string, list<string>> $index */
        $index = [];
        /** @var array<string, array<string, true>> $seen */
        $seen = [];

        try {
            while (false !== ($line = fgets($handle))) {
                $line = $this->toUtf8($line);
                $columns = explode("\t", rtrim($line, "\r\n"));

                if (\count($columns) < 7) {
                    continue;
                }

                $nature = trim($columns[self::COMPO_COL_NATURE]);
                if (self::COMPONENT_NATURE_ACTIVE_SUBSTANCE !== $nature) {
                    continue;
                }

                $cis = trim($columns[self::COMPO_COL_CIS]);
                $substance = trim($columns[self::COMPO_COL_SUBSTANCE_NAME]);
                if ('' === $cis || '' === $substance) {
                    continue;
                }

                $key = strtolower($substance);
                if (isset($seen[$cis][$key])) {
                    continue;
                }

                $seen[$cis][$key] = true;
                $index[$cis][] = $substance;
            }
        } finally {
            fclose($handle);
        }

        return $index;
    }

    private function toUtf8(string $line): string
    {
        $converted = @iconv(self::SOURCE_ENCODING, 'UTF-8//IGNORE', $line);

        return false === $converted ? $line : $converted;
    }
}
