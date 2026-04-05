<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Event;

use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\DomainEvent;
use App\TherapeuticRecord\Domain\Model\DrugReference;
use App\TherapeuticRecord\Domain\Model\Posology;
use App\TherapeuticRecord\Domain\Model\TreatmentId;

/**
 * Un traitement a ete ajoute au bilan therapeutique du patient.
 *
 * Emis par PatientTherapeuticRecord::addTreatment() lorsqu'un nouveau
 * medicament est ajoute au bilan sans violation d'invariant (pas de doublon).
 *
 * Cet evenement declenche en aval l'analyse d'interactions medicamenteuses
 * par le Bounded Context Interaction Analysis.
 */
final readonly class TreatmentAdded implements DomainEvent
{
    public function __construct(
        private PatientId $patientId,
        private TreatmentId $treatmentId,
        private DrugReference $drugReference,
        private Posology $posology,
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

    public function drugReference(): DrugReference
    {
        return $this->drugReference;
    }

    public function posology(): Posology
    {
        return $this->posology;
    }

    public function eventName(): string
    {
        return 'treatment_added';
    }

    public function occurredOn(): \DateTimeImmutable
    {
        return $this->occurredOn;
    }
}
