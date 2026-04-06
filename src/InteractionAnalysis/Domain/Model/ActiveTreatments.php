<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Domain\Model;

use App\TherapeuticRecord\Domain\Model\Treatment;

/**
 * Collection immutable de traitements actifs avec leurs substances DCI normalisees.
 *
 * Sert d'entree au moteur d'interactions : chaque traitement est associe
 * a une ou plusieurs substances DCI normalisees (issues du Drug Catalog).
 */
final readonly class ActiveTreatments
{
    /**
     * @param list<array{treatment: Treatment, substances: list<string>}> $entries
     */
    private function __construct(
        private array $entries,
    ) {
    }

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * Ajoute un traitement avec ses substances DCI normalisees.
     *
     * @param list<string> $normalizedSubstances DCI uppercase depuis le Drug Catalog
     */
    public function withTreatment(Treatment $treatment, array $normalizedSubstances): self
    {
        return new self([...$this->entries, ['treatment' => $treatment, 'substances' => $normalizedSubstances]]);
    }

    /**
     * Liste plate et dedupliquee de toutes les substances DCI normalisees.
     *
     * @return list<string>
     */
    public function allNormalizedSubstances(): array
    {
        $all = [];
        foreach ($this->entries as $entry) {
            foreach ($entry['substances'] as $substance) {
                $all[$substance] = true;
            }
        }

        return array_keys($all);
    }

    /**
     * @return list<Treatment>
     */
    public function treatments(): array
    {
        return array_map(static fn (array $entry): Treatment => $entry['treatment'], $this->entries);
    }

    /**
     * Substances DCI normalisees pour un traitement donne.
     *
     * @return list<string>
     */
    public function substancesFor(Treatment $treatment): array
    {
        foreach ($this->entries as $entry) {
            if ($entry['treatment']->id()->equals($treatment->id())) {
                return $entry['substances'];
            }
        }

        return [];
    }

    /**
     * @return list<array{treatment: Treatment, substances: list<string>}>
     */
    public function entries(): array
    {
        return $this->entries;
    }

    public function count(): int
    {
        return \count($this->entries);
    }

    public function isEmpty(): bool
    {
        return [] === $this->entries;
    }
}
