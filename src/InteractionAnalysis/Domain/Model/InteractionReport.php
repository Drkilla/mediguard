<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Domain\Model;

use App\DrugCatalog\Domain\Model\Severity;
use App\SharedKernel\Domain\PatientId;

/**
 * Rapport d'interactions detectees pour un patient a un instant donne.
 *
 * Value Object immutable contenant toutes les interactions trouvees
 * entre les traitements actifs du patient. Fournit des accesseurs
 * semantiques (maxSeverity, hasCriticalInteraction) pour le workflow d'alertes.
 */
final readonly class InteractionReport
{
    private const array SEVERITY_ORDER = [
        'CI' => 4,
        'AD' => 3,
        'PE' => 2,
        'APEC' => 1,
    ];

    /**
     * @param list<DetectedInteraction> $detectedInteractions
     */
    public function __construct(
        public PatientId $patientId,
        public \DateTimeImmutable $analyzedAt,
        public array $detectedInteractions,
    ) {
    }

    /**
     * Severite maximale parmi les interactions detectees.
     *
     * Ordre : CI > AD > PE > APEC.
     */
    public function maxSeverity(): ?Severity
    {
        if ([] === $this->detectedInteractions) {
            return null;
        }

        $max = null;
        $maxOrder = 0;

        foreach ($this->detectedInteractions as $interaction) {
            $order = self::SEVERITY_ORDER[$interaction->severity->value];
            if ($order > $maxOrder) {
                $maxOrder = $order;
                $max = $interaction->severity;
            }
        }

        return $max;
    }

    /**
     * Indique si au moins une interaction est critique (CI ou AD).
     */
    public function hasCriticalInteraction(): bool
    {
        foreach ($this->detectedInteractions as $interaction) {
            if (\in_array($interaction->severity, [Severity::CI, Severity::AD], true)) {
                return true;
            }
        }

        return false;
    }

    public function count(): int
    {
        return \count($this->detectedInteractions);
    }

    public function isEmpty(): bool
    {
        return [] === $this->detectedInteractions;
    }
}
