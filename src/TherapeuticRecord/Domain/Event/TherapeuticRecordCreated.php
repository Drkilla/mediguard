<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Event;

use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\DomainEvent;

/**
 * Un bilan therapeutique a ete cree pour un patient.
 *
 * Premier evenement emis a la creation du bilan,
 * necessaire pour la reconstitution depuis l'Event Store.
 */
final readonly class TherapeuticRecordCreated implements DomainEvent
{
    public function __construct(
        private PatientId $patientId,
        private \DateTimeImmutable $occurredOn = new \DateTimeImmutable(),
    ) {
    }

    public function patientId(): PatientId
    {
        return $this->patientId;
    }

    public function eventName(): string
    {
        return 'therapeutic_record_created';
    }

    public function occurredOn(): \DateTimeImmutable
    {
        return $this->occurredOn;
    }
}
