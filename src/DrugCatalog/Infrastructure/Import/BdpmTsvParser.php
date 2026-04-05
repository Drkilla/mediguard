<?php

declare(strict_types=1);

namespace App\DrugCatalog\Infrastructure\Import;

use App\DrugCatalog\Domain\Model\Drug;
use App\DrugCatalog\Domain\Model\MarketingStatus;
use App\DrugCatalog\Domain\Service\SubstanceNormalizer;
use App\SharedKernel\Domain\ActiveSubstance;
use App\SharedKernel\Domain\CISCode;

/**
 * Parser des fichiers BDPM (base-donnees-publique.medicaments.gouv.fr).
 *
 * Format : TSV (tab-separated), ISO-8859-15, sans header.
 *
 * Deux fichiers sont necessaires :
 *   - CIS_bdpm.txt       : specialites (CIS, denomination, forme, voies, statut AMM, ...)
 *   - CIS_COMPO_bdpm.txt : compositions (CIS, substance, dosage, nature SA/FT, NumLien, ...)
 *
 * Strategie :
 *   1. Charger CIS_COMPO en memoire en extrayant SA et FT separement
 *   2. Indexer les FT par (CIS, NumLien) pour liaison a la SA correspondante
 *   3. Streamer CIS_bdpm ligne a ligne via yield pour ne pas charger 15k lignes
 *   4. Pour chaque SA, resoudre la FT liee via (CIS, NumLien) puis normaliser
 */
final readonly class BdpmTsvParser
{
    private const string SOURCE_ENCODING = 'ISO-8859-15';
    private const string COMPONENT_NATURE_ACTIVE_SUBSTANCE = 'SA';
    private const string COMPONENT_NATURE_THERAPEUTIC_FRACTION = 'FT';

    // Colonnes CIS_bdpm.txt (0-indexed)
    private const int CIS_COL_CODE = 0;
    private const int CIS_COL_DENOMINATION = 1;
    private const int CIS_COL_ROUTES = 3;
    private const int CIS_COL_MARKETING_STATUS = 4;

    // Colonnes CIS_COMPO_bdpm.txt (0-indexed)
    private const int COMPO_COL_CIS = 0;
    private const int COMPO_COL_SUBSTANCE_NAME = 3;
    private const int COMPO_COL_NATURE = 6;
    private const int COMPO_COL_NUM_LIEN = 7;

    public function __construct(
        private SubstanceNormalizer $normalizer,
    ) {
    }

    /**
     * Parse les deux fichiers et yield les Drug un par un.
     *
     * @return \Generator<int, Drug>
     *
     * @throws \RuntimeException si un fichier est illisible
     */
    public function parse(string $cisFilePath, string $compoFilePath): \Generator
    {
        [$saByCis, $ftByCisNumLien] = $this->parseCompositions($compoFilePath);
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

                $substances = $saByCis[$cisValue] ?? [];
                if ([] === $substances) {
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

                $activeSubstances = [];
                $normalizedSubstances = [];
                foreach ($substances as $sa) {
                    $linkedFt = $ftByCisNumLien[$cisValue][$sa['numLien']] ?? null;
                    $normalized = $this->normalizer->normalize($sa['name'], $linkedFt);

                    $activeSubstances[] = ActiveSubstance::fromString($sa['name']);
                    $normalizedSubstances[] = ActiveSubstance::fromString($normalized);
                }

                yield new Drug(
                    cisCode: CISCode::fromString($cisValue),
                    denomination: trim($columns[self::CIS_COL_DENOMINATION]),
                    activeSubstances: $activeSubstances,
                    normalizedSubstances: $normalizedSubstances,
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
     * Parse le fichier COMPO en deux structures :
     *   - saByCis : liste ordonnee dedupliquee des substances actives par CIS
     *   - ftByCisNumLien : FT indexees par (CIS, NumLien) pour liaison aux SA
     *
     * @return array{
     *     0: array<string, list<array{name: string, numLien: string}>>,
     *     1: array<string, array<string, string>>
     * }
     */
    private function parseCompositions(string $compoFilePath): array
    {
        $handle = @fopen($compoFilePath, 'r');
        if (false === $handle) {
            throw new \RuntimeException(sprintf('Impossible d\'ouvrir le fichier COMPO : %s', $compoFilePath));
        }

        /** @var array<string, list<array{name: string, numLien: string}>> $saByCis */
        $saByCis = [];
        /** @var array<string, array<string, string>> $ftByCisNumLien */
        $ftByCisNumLien = [];
        /** @var array<string, array<string, true>> $seenSa */
        $seenSa = [];

        try {
            while (false !== ($line = fgets($handle))) {
                $line = $this->toUtf8($line);
                $columns = explode("\t", rtrim($line, "\r\n"));

                if (\count($columns) < 8) {
                    continue;
                }

                $nature = trim($columns[self::COMPO_COL_NATURE]);
                $cis = trim($columns[self::COMPO_COL_CIS]);
                $substance = trim($columns[self::COMPO_COL_SUBSTANCE_NAME]);
                $numLien = trim($columns[self::COMPO_COL_NUM_LIEN]);

                if ('' === $cis || '' === $substance || '' === $numLien) {
                    continue;
                }

                if (self::COMPONENT_NATURE_THERAPEUTIC_FRACTION === $nature) {
                    // Une FT par (CIS, NumLien) : en cas de doublon, premiere gagne
                    if (!isset($ftByCisNumLien[$cis][$numLien])) {
                        $ftByCisNumLien[$cis][$numLien] = $substance;
                    }
                    continue;
                }

                if (self::COMPONENT_NATURE_ACTIVE_SUBSTANCE !== $nature) {
                    continue;
                }

                // Dedup par (CIS, nom normalise lowercase)
                $dedupKey = strtolower($substance);
                if (isset($seenSa[$cis][$dedupKey])) {
                    continue;
                }
                $seenSa[$cis][$dedupKey] = true;
                $saByCis[$cis][] = ['name' => $substance, 'numLien' => $numLien];
            }
        } finally {
            fclose($handle);
        }

        return [$saByCis, $ftByCisNumLien];
    }

    private function toUtf8(string $line): string
    {
        $converted = @iconv(self::SOURCE_ENCODING, 'UTF-8//IGNORE', $line);

        return false === $converted ? $line : $converted;
    }
}
