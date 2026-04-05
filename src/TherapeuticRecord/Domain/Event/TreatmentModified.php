<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Event;

use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\Domain\UserId;
use App\SharedKernel\EventSourcing\DomainEvent;
use App\TherapeuticRecord\Domain\Model\ModificationReason;
use App\TherapeuticRecord\Domain\Model\Posology;
use App\TherapeuticRecord\Domain\Model\TreatmentId;

/**
 * La posologie d'un traitement a ete modifiee dans le bilan therapeutique du patient.
 *
 * Emis par PatientTherapeuticRecord::modifyPosology() lorsqu'un professionnel
 * de sante ajuste la posologie d'un traitement actif (ex: augmentation dose AVK
 * suite a un INR trop bas).
 *
 * Cet evenement peut declencher en aval :
 * - La re-evaluation des alertes d'interactions (Interaction Analysis)
 * - La notification au prescripteur (Alert & Decision)
 */
final readonly class TreatmentModified implements DomainEvent
{
    public function __construct(
        private PatientId $patientId,
        private TreatmentId $treatmentId,
        private Posology $oldPosology,
        private Posology $newPosology,
        private ModificationReason $reason,
        private UserId $modifiedBy,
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

    public function oldPosology(): Posology
    {
        return $this->oldPosology;
    }

    public function newPosology(): Posology
    {
        return $this->newPosology;
    }

    public function reason(): ModificationReason
    {
        return $this->reason;
    }

    /**
     * Qui a modifie la posologie — tracabilite reglementaire pharmacovigilance.
     */
    public function modifiedBy(): UserId
    {
        return $this->modifiedBy;
    }

    public function eventName(): string
    {
        return 'treatment_modified';
    }

    public function occurredOn(): \DateTimeImmutable
    {
        return $this->occurredOn;
    }
}
