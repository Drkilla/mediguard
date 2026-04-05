<?php

declare(strict_types=1);

namespace App\DrugCatalog\Domain\Port;

use App\DrugCatalog\Domain\Model\DrugInteraction;

/**
 * Port de lecture du Thesaurus ANSM des interactions medicamenteuses.
 *
 * Contrat abstrait : l'implementation concrete (Cycle 2) interrogera
 * la table read-model "drug_interactions".
 */
interface DrugInteractionRepositoryInterface
{
    /**
     * Persiste une interaction (upsert sur le couple substance_a, substance_b).
     *
     * L'ordre des substances est directionnel et preserve depuis le Thesaurus :
     * substanceA = protagoniste (contexte), substanceB = substance ajoutee.
     * La bidirectionnalite est geree cote lecture par findBySubstances.
     */
    public function save(DrugInteraction $interaction): void;

    /**
     * Recherche l'interaction entre deux substances/classes (ordre indifferent).
     */
    public function findBySubstances(string $substanceA, string $substanceB): ?DrugInteraction;

    /**
     * Retourne toutes les interactions impliquant une substance/classe donnee
     * (que ce soit en position A ou B).
     *
     * @return array<int, DrugInteraction>
     */
    public function findBySubstance(string $substance): array;
}
