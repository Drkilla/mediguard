<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Domain\Model;

use App\DrugCatalog\Domain\Model\Severity;
use App\InteractionAnalysis\Domain\Event\CriticalInteractionDetected;
use App\InteractionAnalysis\Domain\Event\InteractionAnalysisCompleted;
use App\InteractionAnalysis\Domain\Event\InteractionAnalysisUpdated;
use App\InteractionAnalysis\Domain\Event\NewCriticalInteractionFound;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\AggregateRoot;

/**
 * Rapport d'interactions medicamenteuses d'un patient — Aggregate Root Event Sourced.
 *
 * Un rapport par patient. Persiste l'historique des analyses d'interactions
 * pour assurer la tracabilite et declencher des alertes cliniques.
 *
 * @invariant Un seul rapport existe par patient (identifie par PatientId).
 */
final class PatientInteractionReport extends AggregateRoot
{
    private PatientId $patientId;

    /** @var list<DetectedInteraction> */
    private array $detectedInteractions = [];

    private \DateTimeImmutable $analyzedAt;

    private ?Severity $previousMaxSeverity = null;

    /**
     * Premiere analyse d'interactions pour un patient.
     *
     * @return self Aggregate hydrate avec les interactions detectees
     */
    public static function analyze(PatientId $patientId, InteractionReport $report): self
    {
        $aggregate = new self();

        $aggregate->recordThat(new InteractionAnalysisCompleted(
            $patientId,
            $report->count(),
            $report->maxSeverity(),
            $report->analyzedAt,
            $report->detectedInteractions,
        ));

        foreach ($report->detectedInteractions as $interaction) {
            if (\in_array($interaction->severity, [Severity::CI, Severity::AD], true)) {
                $aggregate->recordThat(new CriticalInteractionDetected(
                    $patientId,
                    $interaction->substanceA,
                    $interaction->substanceB,
                    $interaction->severity,
                    $interaction->clinicalRisk,
                ));
            }
        }

        return $aggregate;
    }

    /**
     * Met a jour le rapport suite a un changement de traitement.
     *
     * Compare avec l'etat precedent pour detecter de nouvelles
     * interactions critiques (CI/AD) non presentes auparavant.
     */
    public function update(InteractionReport $report): void
    {
        $previousCount = \count($this->detectedInteractions);
        $previousKeys = $this->criticalDeduplicationKeys();

        $this->recordThat(new InteractionAnalysisUpdated(
            $this->patientId,
            $report->count(),
            $previousCount,
            $report->maxSeverity(),
            $report->detectedInteractions,
        ));

        foreach ($report->detectedInteractions as $interaction) {
            if (\in_array($interaction->severity, [Severity::CI, Severity::AD], true)) {
                if (!\in_array($interaction->deduplicationKey(), $previousKeys, true)) {
                    $this->recordThat(new NewCriticalInteractionFound(
                        $this->patientId,
                        $interaction->substanceA,
                        $interaction->substanceB,
                        $interaction->severity,
                        $interaction->clinicalRisk,
                    ));
                }
            }
        }
    }

    public function aggregateId(): string
    {
        return $this->patientId->toString();
    }

    public function patientId(): PatientId
    {
        return $this->patientId;
    }

    /**
     * @return list<DetectedInteraction>
     */
    public function detectedInteractions(): array
    {
        return $this->detectedInteractions;
    }

    public function analyzedAt(): \DateTimeImmutable
    {
        return $this->analyzedAt;
    }

    public function previousMaxSeverity(): ?Severity
    {
        return $this->previousMaxSeverity;
    }

    /**
     * Cles de deduplication des interactions critiques actuelles.
     *
     * @return list<string>
     */
    private function criticalDeduplicationKeys(): array
    {
        $keys = [];
        foreach ($this->detectedInteractions as $interaction) {
            if (\in_array($interaction->severity, [Severity::CI, Severity::AD], true)) {
                $keys[] = $interaction->deduplicationKey();
            }
        }

        return $keys;
    }

    // -----------------------------------------------------------------------
    // Apply methods — pure state mutation
    // -----------------------------------------------------------------------

    protected function applyInteractionAnalysisCompleted(InteractionAnalysisCompleted $event): void
    {
        $this->patientId = $event->patientId();
        $this->analyzedAt = $event->analyzedAt();
        $this->detectedInteractions = $event->detectedInteractions();
    }

    /**
     * Notification event — etat deja porte par InteractionAnalysisCompleted.
     */
    protected function applyCriticalInteractionDetected(CriticalInteractionDetected $event): void
    {
    }

    protected function applyInteractionAnalysisUpdated(InteractionAnalysisUpdated $event): void
    {
        $this->previousMaxSeverity = $event->maxSeverity();
        $this->detectedInteractions = $event->detectedInteractions();
    }

    /**
     * Notification event — etat deja porte par InteractionAnalysisUpdated.
     */
    protected function applyNewCriticalInteractionFound(NewCriticalInteractionFound $event): void
    {
    }
}
