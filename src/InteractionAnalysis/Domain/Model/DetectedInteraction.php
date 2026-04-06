<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Domain\Model;

use App\DrugCatalog\Domain\Model\Severity;

/**
 * Interaction medicamenteuse detectee entre deux substances.
 *
 * Value Object immutable portant le detail complet : les deux substances impliquees,
 * la severite, le risque clinique, et le chemin de detection (direct ou via classe).
 */
final readonly class DetectedInteraction
{
    public function __construct(
        public string $substanceA,
        public string $substanceB,
        public Severity $severity,
        public string $clinicalRisk,
        public ?string $mechanism,
        public string $recommendation,
        public MatchType $matchType,
        public ?string $classNameA = null,
        public ?string $classNameB = null,
    ) {
    }

    /**
     * Cle de deduplication : paire de substances triee + severite.
     *
     * Garantit qu'une meme interaction (A,B) et (B,A) ne remonte qu'une fois.
     */
    public function deduplicationKey(): string
    {
        $pair = [$this->substanceA, $this->substanceB];
        sort($pair);

        return implode('|', $pair) . '|' . $this->severity->value;
    }
}
