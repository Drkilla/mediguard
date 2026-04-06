<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Domain\Event;

use App\DrugCatalog\Domain\Model\Severity;
use App\InteractionAnalysis\Domain\Model\DetectedInteraction;
use App\InteractionAnalysis\Domain\Model\MatchType;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\DomainEvent;

/**
 * Analyse d'interactions terminee pour un patient.
 *
 * Emis par PatientInteractionReport::analyze() lors de la premiere
 * analyse d'interactions pour un patient donne. Porte les interactions
 * detectees pour permettre la reconstitution de l'etat de l'agregat.
 */
final readonly class InteractionAnalysisCompleted implements DomainEvent
{
    /**
     * @param list<DetectedInteraction> $detectedInteractions
     */
    public function __construct(
        private PatientId $patientId,
        private int $interactionCount,
        private ?Severity $maxSeverity,
        private \DateTimeImmutable $analyzedAt,
        private array $detectedInteractions,
        private \DateTimeImmutable $occurredOn = new \DateTimeImmutable(),
    ) {
    }

    public function patientId(): PatientId
    {
        return $this->patientId;
    }

    public function interactionCount(): int
    {
        return $this->interactionCount;
    }

    public function maxSeverity(): ?Severity
    {
        return $this->maxSeverity;
    }

    public function analyzedAt(): \DateTimeImmutable
    {
        return $this->analyzedAt;
    }

    /**
     * @return list<DetectedInteraction>
     */
    public function detectedInteractions(): array
    {
        return $this->detectedInteractions;
    }

    public function eventName(): string
    {
        return 'interaction_analysis_completed';
    }

    public function occurredOn(): \DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function toPayload(): array
    {
        return [
            'patient_id' => $this->patientId->toString(),
            'interaction_count' => $this->interactionCount,
            'max_severity' => $this->maxSeverity?->value,
            'analyzed_at' => $this->analyzedAt->format('Y-m-d\TH:i:s.uP'),
            'detected_interactions' => array_map(
                static fn (DetectedInteraction $i): array => [
                    'substance_a' => $i->substanceA,
                    'substance_b' => $i->substanceB,
                    'severity' => $i->severity->value,
                    'clinical_risk' => $i->clinicalRisk,
                    'mechanism' => $i->mechanism,
                    'recommendation' => $i->recommendation,
                    'match_type' => $i->matchType->value,
                    'class_name_a' => $i->classNameA,
                    'class_name_b' => $i->classNameB,
                ],
                $this->detectedInteractions,
            ),
        ];
    }

    public static function fromPayload(array $payload, \DateTimeImmutable $occurredOn): self
    {
        \assert(\is_string($payload['patient_id']));
        \assert(\is_int($payload['interaction_count']));
        \assert(\is_string($payload['max_severity']) || null === $payload['max_severity']);
        \assert(\is_string($payload['analyzed_at']));
        \assert(\is_array($payload['detected_interactions']));

        $interactions = array_map(
            static function (mixed $item): DetectedInteraction {
                \assert(\is_array($item));
                \assert(\is_string($item['substance_a']));
                \assert(\is_string($item['substance_b']));
                \assert(\is_string($item['severity']));
                \assert(\is_string($item['clinical_risk']));
                \assert(\is_string($item['mechanism']) || null === $item['mechanism']);
                \assert(\is_string($item['recommendation']));
                \assert(\is_string($item['match_type']));
                \assert(\is_string($item['class_name_a']) || null === $item['class_name_a']);
                \assert(\is_string($item['class_name_b']) || null === $item['class_name_b']);

                return new DetectedInteraction(
                    $item['substance_a'],
                    $item['substance_b'],
                    Severity::from($item['severity']),
                    $item['clinical_risk'],
                    $item['mechanism'],
                    $item['recommendation'],
                    MatchType::from($item['match_type']),
                    $item['class_name_a'],
                    $item['class_name_b'],
                );
            },
            $payload['detected_interactions'],
        );

        return new self(
            PatientId::fromString($payload['patient_id']),
            $payload['interaction_count'],
            null !== $payload['max_severity'] ? Severity::from($payload['max_severity']) : null,
            new \DateTimeImmutable($payload['analyzed_at']),
            array_values($interactions),
            $occurredOn,
        );
    }
}
