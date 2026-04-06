<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Domain\Port;

use App\InteractionAnalysis\Domain\Model\DetectedInteraction;

/**
 * Port ACL : consultation des interactions medicamenteuses.
 *
 * Abstraction du Drug Catalog (supporting) pour le core domain Interaction Analysis.
 * L'implementation concrete traduit les read models DrugInteraction en DetectedInteraction (VO du core).
 */
interface DrugInteractionLookupInterface
{
    /**
     * Lookup direct : interaction entre substanceA et substanceB.
     */
    public function findDirectInteraction(string $substanceA, string $substanceB): ?DetectedInteraction;

    /**
     * Toutes les classes therapeutiques auxquelles appartient cette substance.
     *
     * @return list<string>
     */
    public function findClassesForSubstance(string $substance): array;

    /**
     * Toutes les interactions ou la classe est protagoniste.
     *
     * @return list<DetectedInteraction>
     */
    public function findInteractionsByClass(string $className): array;
}
