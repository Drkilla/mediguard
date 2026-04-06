<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Domain\Event;

use App\DrugCatalog\Domain\Model\Severity;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\DomainEvent;

/**
 * Interaction critique detectee lors de l'analyse (CI ou AD).
 *
 * Emis pour chaque interaction de severite CI ou AD trouvee.
 * Declenchera en Phase 4 le workflow d'alerte clinique.
 */
final readonly class CriticalInteractionDetected implements DomainEvent
{
    public function __construct(
        private PatientId $patientId,
        private string $substanceA,
        private string $substanceB,
        private Severity $severity,
        private string $clinicalRisk,
        private \DateTimeImmutable $occurredOn = new \DateTimeImmutable(),
    ) {
    }

    public function patientId(): PatientId
    {
        return $this->patientId;
    }

    public function substanceA(): string
    {
        return $this->substanceA;
    }

    public function substanceB(): string
    {
        return $this->substanceB;
    }

    public function severity(): Severity
    {
        return $this->severity;
    }

    public function clinicalRisk(): string
    {
        return $this->clinicalRisk;
    }

    public function eventName(): string
    {
        return 'critical_interaction_detected';
    }

    public function occurredOn(): \DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function toPayload(): array
    {
        return [
            'patient_id' => $this->patientId->toString(),
            'substance_a' => $this->substanceA,
            'substance_b' => $this->substanceB,
            'severity' => $this->severity->value,
            'clinical_risk' => $this->clinicalRisk,
        ];
    }

    public static function fromPayload(array $payload, \DateTimeImmutable $occurredOn): self
    {
        \assert(\is_string($payload['patient_id']));
        \assert(\is_string($payload['substance_a']));
        \assert(\is_string($payload['substance_b']));
        \assert(\is_string($payload['severity']));
        \assert(\is_string($payload['clinical_risk']));

        return new self(
            PatientId::fromString($payload['patient_id']),
            $payload['substance_a'],
            $payload['substance_b'],
            Severity::from($payload['severity']),
            $payload['clinical_risk'],
            $occurredOn,
        );
    }
}
