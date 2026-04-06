<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Infrastructure\ACL;

use App\DrugCatalog\Domain\Model\DrugInteraction;
use App\DrugCatalog\Domain\Port\DrugInteractionRepositoryInterface;
use App\DrugCatalog\Domain\Port\TherapeuticClassRepositoryInterface;
use App\InteractionAnalysis\Domain\Model\DetectedInteraction;
use App\InteractionAnalysis\Domain\Model\MatchType;
use App\InteractionAnalysis\Domain\Port\DrugInteractionLookupInterface;

/**
 * Anti-Corruption Layer : traduit les read models Drug Catalog en VOs Interaction Analysis.
 *
 * Isole le core domain des details d'implementation du supporting context.
 */
final readonly class ThesaurusInteractionLookup implements DrugInteractionLookupInterface
{
    public function __construct(
        private DrugInteractionRepositoryInterface $interactionRepository,
        private TherapeuticClassRepositoryInterface $classRepository,
    ) {
    }

    public function findDirectInteraction(string $substanceA, string $substanceB): ?DetectedInteraction
    {
        $interaction = $this->interactionRepository->findBySubstances($substanceA, $substanceB);

        if (null === $interaction) {
            return null;
        }

        return $this->translate($interaction, MatchType::DIRECT);
    }

    public function findClassesForSubstance(string $substance): array
    {
        return $this->classRepository->findClassesForSubstance($substance);
    }

    public function findInteractionsByClass(string $className): array
    {
        $interactions = $this->interactionRepository->findBySubstance($className);

        return array_values(array_map(
            fn (DrugInteraction $i): DetectedInteraction => $this->translate($i, MatchType::DIRECT),
            $interactions,
        ));
    }

    private function translate(DrugInteraction $interaction, MatchType $matchType): DetectedInteraction
    {
        return new DetectedInteraction(
            substanceA: $interaction->substanceA,
            substanceB: $interaction->substanceB,
            severity: $interaction->severity,
            clinicalRisk: $interaction->clinicalRisk,
            mechanism: $interaction->mechanism,
            recommendation: $interaction->recommendation,
            matchType: $matchType,
        );
    }
}
