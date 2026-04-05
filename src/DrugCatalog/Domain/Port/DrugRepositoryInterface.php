<?php

declare(strict_types=1);

namespace App\DrugCatalog\Domain\Port;

use App\DrugCatalog\Domain\Model\Drug;
use App\SharedKernel\Domain\ActiveSubstance;
use App\SharedKernel\Domain\CISCode;

/**
 * Port de lecture du catalogue des specialites pharmaceutiques.
 *
 * Contrat abstrait : l'implementation concrete (Cycle 2) interrogera
 * la table read-model "drugs" alimentee par l'import BDPM.
 */
interface DrugRepositoryInterface
{
    /**
     * Persiste une specialite (upsert sur le Code CIS).
     *
     * Idempotent : un re-import avec le meme CIS met a jour les colonnes
     * mutables (denomination, substances, statut, updated_at).
     */
    public function save(Drug $drug): void;

    /**
     * Recupere une specialite par son Code CIS.
     */
    public function findByCIS(CISCode $cisCode): ?Drug;

    /**
     * Recherche par denomination (ILIKE '%query%').
     *
     * @return array<int, Drug>
     */
    public function searchByName(string $query, int $limit = 20): array;

    /**
     * Retourne toutes les specialites contenant une substance active donnee
     * dans sa forme BDPM d'origine (ex : "WARFARINE SODIQUE").
     *
     * @return array<int, Drug>
     */
    public function findBySubstance(ActiveSubstance $substance): array;

    /**
     * Retourne toutes les specialites dont la DCI normalisee correspond.
     * Utilise par InteractionAnalysis pour matcher les interactions du
     * Thesaurus ANSM (indexees par DCI simplifiee, ex : "WARFARINE").
     *
     * @return array<int, Drug>
     */
    public function findByNormalizedSubstance(ActiveSubstance $substance): array;
}
