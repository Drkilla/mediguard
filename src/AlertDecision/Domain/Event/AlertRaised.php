<?php

declare(strict_types=1);

namespace App\AlertDecision\Domain\Event;

use App\AlertDecision\Domain\Model\AlertId;
use App\DrugCatalog\Domain\Model\Severity;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\DomainEvent;

/**
 * Une alerte clinique a ete levee suite a la detection d'une interaction
 * medicamenteuse entre deux substances actives.
 *
 * Emis par ClinicalAlert::raise() lors de la creation d'une nouvelle alerte.
 */
final readonly class AlertRaised implements DomainEvent
{
    public function __construct(
        private AlertId $alertId,
        private PatientId $patientId,
        private string $substanceA,
        private string $substanceB,
        private Severity $severity,
        private string $clinicalRisk,
        private \DateTimeImmutable $occurredOn = new \DateTimeImmutable(),
    ) {
    }

    public function alertId(): AlertId
    {
        return $this->alertId;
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
        return 'alert_raised';
    }

    public function occurredOn(): \DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function toPayload(): array
    {
        return [
            'alert_id' => $this->alertId->toString(),
            'patient_id' => $this->patientId->toString(),
            'substance_a' => $this->substanceA,
            'substance_b' => $this->substanceB,
            'severity' => $this->severity->value,
            'clinical_risk' => $this->clinicalRisk,
        ];
    }

    public static function fromPayload(array $payload, \DateTimeImmutable $occurredOn): self
    {
        \assert(\is_string($payload['alert_id']));
        \assert(\is_string($payload['patient_id']));
        \assert(\is_string($payload['substance_a']));
        \assert(\is_string($payload['substance_b']));
        \assert(\is_string($payload['severity']));
        \assert(\is_string($payload['clinical_risk']));

        return new self(
            AlertId::fromString($payload['alert_id']),
            PatientId::fromString($payload['patient_id']),
            $payload['substance_a'],
            $payload['substance_b'],
            Severity::from($payload['severity']),
            $payload['clinical_risk'],
            $occurredOn,
        );
    }
}
