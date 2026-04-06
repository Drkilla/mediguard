<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Domain\Event;

use App\DrugCatalog\Domain\Model\Severity;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\DomainEvent;

/**
 * Nouvelle interaction critique detectee par rapport a l'analyse precedente.
 *
 * Emis par PatientInteractionReport::update() lorsqu'une interaction
 * CI ou AD n'existait pas dans le rapport precedent. Permet de
 * distinguer les alertes deja connues des nouvelles menaces.
 */
final readonly class NewCriticalInteractionFound implements DomainEvent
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
        return 'new_critical_interaction_found';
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
