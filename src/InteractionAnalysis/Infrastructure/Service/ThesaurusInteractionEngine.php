<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Infrastructure\Service;

use App\InteractionAnalysis\Domain\Model\ActiveTreatments;
use App\InteractionAnalysis\Domain\Model\DetectedInteraction;
use App\InteractionAnalysis\Domain\Model\InteractionReport;
use App\InteractionAnalysis\Domain\Model\MatchType;
use App\InteractionAnalysis\Domain\Port\DrugInteractionLookupInterface;
use App\InteractionAnalysis\Domain\Service\InteractionEngine;
use App\SharedKernel\Domain\PatientId;
use App\TherapeuticRecord\Domain\Model\Treatment;

/**
 * Implementation du moteur d'interactions base sur le Thesaurus ANSM.
 *
 * Algorithme : pour chaque paire de substances (provenant de traitements differents),
 * cherche une interaction par lookup direct, puis par classes therapeutiques.
 * Deduplique par paire (substanceA, substanceB) triee + severite.
 */
final readonly class ThesaurusInteractionEngine implements InteractionEngine
{
    public function __construct(
        private DrugInteractionLookupInterface $lookup,
    ) {
    }

    public function analyzeAll(PatientId $patientId, ActiveTreatments $treatments): InteractionReport
    {
        $detected = [];
        $entries = $treatments->entries();

        for ($i = 0, $count = \count($entries); $i < $count; ++$i) {
            for ($j = $i + 1; $j < $count; ++$j) {
                $this->crossSubstances(
                    $entries[$i]['substances'],
                    $entries[$j]['substances'],
                    $detected,
                );
            }
        }

        return new InteractionReport(
            $patientId,
            new \DateTimeImmutable(),
            $this->deduplicate($detected),
        );
    }

    public function analyzeIncremental(
        PatientId $patientId,
        ActiveTreatments $existing,
        Treatment $newTreatment,
    ): InteractionReport {
        $newSubstances = $existing->substancesFor($newTreatment);

        if ([] === $newSubstances) {
            return new InteractionReport($patientId, new \DateTimeImmutable(), []);
        }

        $existingSubstances = [];
        foreach ($existing->entries() as $entry) {
            if (!$entry['treatment']->id()->equals($newTreatment->id())) {
                foreach ($entry['substances'] as $s) {
                    $existingSubstances[$s] = true;
                }
            }
        }

        $detected = [];
        $this->crossSubstances(
            $newSubstances,
            array_keys($existingSubstances),
            $detected,
        );

        return new InteractionReport(
            $patientId,
            new \DateTimeImmutable(),
            $this->deduplicate($detected),
        );
    }

    /**
     * Croise deux listes de substances et collecte les interactions detectees.
     *
     * @param list<string>                       $substancesA
     * @param list<string>                       $substancesB
     * @param array<string, DetectedInteraction> $detected indexed by deduplication key
     */
    private function crossSubstances(array $substancesA, array $substancesB, array &$detected): void
    {
        foreach ($substancesA as $subA) {
            foreach ($substancesB as $subB) {
                if ($subA === $subB) {
                    continue;
                }

                $this->findInteraction($subA, $subB, $detected);
            }
        }
    }

    /**
     * Cherche une interaction entre deux substances par tous les chemins possibles.
     *
     * 1. Direct subA ↔ subB
     * 2. Classes de subA → interactions classe ↔ subB
     * 3. Classes de subB → interactions subA ↔ classe
     * 4. Classes de subA × classes de subB → interactions classe ↔ classe
     *
     * @param array<string, DetectedInteraction> $detected
     */
    private function findInteraction(string $subA, string $subB, array &$detected): void
    {
        // 1. Direct lookup
        $direct = $this->lookup->findDirectInteraction($subA, $subB);
        if (null !== $direct) {
            $interaction = new DetectedInteraction(
                substanceA: $subA,
                substanceB: $subB,
                severity: $direct->severity,
                clinicalRisk: $direct->clinicalRisk,
                mechanism: $direct->mechanism,
                recommendation: $direct->recommendation,
                matchType: MatchType::DIRECT,
            );
            $detected[$interaction->deduplicationKey()] = $interaction;

            return;
        }

        // 2. Via classes de subA
        $classesA = $this->lookup->findClassesForSubstance($subA);
        foreach ($classesA as $classA) {
            $viaClassA = $this->lookup->findDirectInteraction($classA, $subB);
            if (null !== $viaClassA) {
                $interaction = new DetectedInteraction(
                    substanceA: $subA,
                    substanceB: $subB,
                    severity: $viaClassA->severity,
                    clinicalRisk: $viaClassA->clinicalRisk,
                    mechanism: $viaClassA->mechanism,
                    recommendation: $viaClassA->recommendation,
                    matchType: MatchType::VIA_CLASS_A,
                    classNameA: $classA,
                );
                $detected[$interaction->deduplicationKey()] = $interaction;

                return;
            }
        }

        // 3. Via classes de subB
        $classesB = $this->lookup->findClassesForSubstance($subB);
        foreach ($classesB as $classB) {
            $viaClassB = $this->lookup->findDirectInteraction($subA, $classB);
            if (null !== $viaClassB) {
                $interaction = new DetectedInteraction(
                    substanceA: $subA,
                    substanceB: $subB,
                    severity: $viaClassB->severity,
                    clinicalRisk: $viaClassB->clinicalRisk,
                    mechanism: $viaClassB->mechanism,
                    recommendation: $viaClassB->recommendation,
                    matchType: MatchType::VIA_CLASS_B,
                    classNameB: $classB,
                );
                $detected[$interaction->deduplicationKey()] = $interaction;

                return;
            }
        }

        // 4. Via classes des deux cotes
        foreach ($classesA as $classA) {
            foreach ($classesB as $classB) {
                $viaBoth = $this->lookup->findDirectInteraction($classA, $classB);
                if (null !== $viaBoth) {
                    $interaction = new DetectedInteraction(
                        substanceA: $subA,
                        substanceB: $subB,
                        severity: $viaBoth->severity,
                        clinicalRisk: $viaBoth->clinicalRisk,
                        mechanism: $viaBoth->mechanism,
                        recommendation: $viaBoth->recommendation,
                        matchType: MatchType::VIA_BOTH_CLASSES,
                        classNameA: $classA,
                        classNameB: $classB,
                    );
                    $detected[$interaction->deduplicationKey()] = $interaction;

                    return;
                }
            }
        }
    }

    /**
     * @param array<string, DetectedInteraction> $detected
     * @return list<DetectedInteraction>
     */
    private function deduplicate(array $detected): array
    {
        return array_values($detected);
    }
}
