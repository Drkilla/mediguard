<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Event;

use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\Domain\UserId;
use App\SharedKernel\EventSourcing\DomainEvent;
use App\TherapeuticRecord\Domain\Model\StopReason;
use App\TherapeuticRecord\Domain\Model\TreatmentId;

/**
 * Un traitement a ete arrete dans le bilan therapeutique du patient.
 *
 * Emis par PatientTherapeuticRecord::stopTreatment() lorsqu'un traitement
 * actif est arrete avec un motif medical valide.
 *
 * Cet evenement peut declencher en aval :
 * - La mise a jour des alertes d'interactions (Interaction Analysis)
 * - La notification au prescripteur (Alert & Decision)
 */
final readonly class TreatmentStopped implements DomainEvent
{
    public function __construct(
        private PatientId $patientId,
        private TreatmentId $treatmentId,
        private StopReason $stopReason,
        private UserId $stoppedBy,
        private \DateTimeImmutable $occurredOn = new \DateTimeImmutable(),
    ) {
    }

    public function patientId(): PatientId
    {
        return $this->patientId;
    }

    public function treatmentId(): TreatmentId
    {
        return $this->treatmentId;
    }

    public function stopReason(): StopReason
    {
        return $this->stopReason;
    }

    /**
     * Qui a decide l'arret — tracabilite reglementaire pharmacovigilance.
     */
    public function stoppedBy(): UserId
    {
        return $this->stoppedBy;
    }

    public function eventName(): string
    {
        return 'treatment_stopped';
    }

    public function occurredOn(): \DateTimeImmutable
    {
        return $this->occurredOn;
    }
}
