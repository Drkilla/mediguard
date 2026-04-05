<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Model;

/**
 * Traitement — entite enfant de l'agregat PatientTherapeuticRecord.
 *
 * Represente un medicament pris par le patient avec sa posologie
 * et son statut courant. N'est pas un Aggregate Root : son cycle de vie
 * est gere exclusivement par PatientTherapeuticRecord.
 *
 * Immutable du point de vue externe (pas de setters publics).
 * Les transitions de statut seront gerees par l'Aggregate via des Domain Events.
 */
final readonly class Treatment
{
    public function __construct(
        private TreatmentId $id,
        private DrugReference $drug,
        private Posology $posology,
        private TreatmentStatus $status,
    ) {
    }

    public function id(): TreatmentId
    {
        return $this->id;
    }

    public function drug(): DrugReference
    {
        return $this->drug;
    }

    public function posology(): Posology
    {
        return $this->posology;
    }

    public function status(): TreatmentStatus
    {
        return $this->status;
    }

    /**
     * Indique si le traitement est actuellement actif.
     */
    public function isActive(): bool
    {
        return $this->status === TreatmentStatus::Active;
    }

    /**
     * Retourne une nouvelle instance avec le statut modifie.
     *
     * Pattern "clone with" pour les objets readonly :
     * les autres proprietes restent inchangees.
     */
    public function withStatus(TreatmentStatus $newStatus): self
    {
        return new self(
            $this->id,
            $this->drug,
            $this->posology,
            $newStatus,
        );
    }

    /**
     * Retourne une nouvelle instance avec la posologie modifiee.
     *
     * Pattern "clone with" pour les objets readonly :
     * les autres proprietes (id, drug, status) restent inchangees.
     */
    public function withPosology(Posology $newPosology): self
    {
        return new self(
            $this->id,
            $this->drug,
            $newPosology,
            $this->status,
        );
    }
}
