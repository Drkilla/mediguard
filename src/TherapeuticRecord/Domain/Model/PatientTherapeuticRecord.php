<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Model;

use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\Domain\UserId;
use App\SharedKernel\EventSourcing\AggregateRoot;
use App\TherapeuticRecord\Domain\Event\TherapeuticRecordCreated;
use App\TherapeuticRecord\Domain\Event\TreatmentAdded;
use App\TherapeuticRecord\Domain\Event\TreatmentModified;
use App\TherapeuticRecord\Domain\Event\TreatmentStopped;
use App\TherapeuticRecord\Domain\Exception\DuplicateTreatmentException;
use App\TherapeuticRecord\Domain\Exception\IdenticalPosologyException;
use App\TherapeuticRecord\Domain\Exception\TreatmentAlreadyStoppedException;
use App\TherapeuticRecord\Domain\Exception\TreatmentNotFoundException;

/**
 * Bilan medicamenteux du patient — Aggregate Root Event Sourced.
 *
 * Centralise l'ensemble des traitements actifs d'un patient et protege
 * les invariants metier :
 * - Pas de doublon : un meme medicament (CISCode) ne peut pas apparaitre
 *   deux fois en statut Active dans le bilan.
 *
 * Toute mutation passe par recordThat() qui emet un Domain Event
 * et applique le changement d'etat via la convention apply{EventName}.
 *
 * @invariant Un patient ne peut pas avoir deux traitements actifs pour le meme CISCode.
 * @invariant Un traitement ne peut etre arrete que s'il existe et est actuellement actif.
 * @invariant La posologie d'un traitement ne peut etre modifiee que si le traitement existe, est actif, et la nouvelle posologie est differente.
 */
final class PatientTherapeuticRecord extends AggregateRoot
{
    private PatientId $patientId;

    /** @var array<int, Treatment> */
    private array $treatments = [];

    /**
     * Cree un nouveau bilan therapeutique vide pour un patient.
     */
    public static function create(PatientId $patientId): self
    {
        $record = new self();
        $record->recordThat(new TherapeuticRecordCreated($patientId));

        return $record;
    }

    public function aggregateId(): string
    {
        return $this->patientId->toString();
    }

    /**
     * Ajoute un traitement au bilan therapeutique.
     *
     * @throws DuplicateTreatmentException si un traitement actif avec le meme CISCode existe deja
     */
    public function addTreatment(TreatmentId $id, DrugReference $drug, Posology $posology): void
    {
        $this->guardAgainstDuplicateActiveDrug($drug);

        $this->recordThat(new TreatmentAdded(
            $this->patientId,
            $id,
            $drug,
            $posology,
        ));
    }

    /**
     * Arrete un traitement actif du bilan therapeutique.
     *
     * @throws TreatmentNotFoundException si le traitement n'existe pas dans le bilan
     * @throws TreatmentAlreadyStoppedException si le traitement est deja arrete
     */
    public function stopTreatment(TreatmentId $treatmentId, StopReason $reason, UserId $stoppedBy): void
    {
        $treatment = $this->findTreatmentById($treatmentId);

        if ($treatment === null) {
            throw TreatmentNotFoundException::forTreatmentId($treatmentId);
        }

        if (!$treatment->isActive()) {
            throw TreatmentAlreadyStoppedException::forTreatmentId($treatmentId);
        }

        $this->recordThat(new TreatmentStopped(
            $this->patientId,
            $treatmentId,
            $reason,
            $stoppedBy,
        ));
    }

    /**
     * Modifie la posologie d'un traitement actif du bilan therapeutique.
     *
     * Cas d'usage : ajustement posologique suite a un resultat biologique
     * (ex: augmentation dose AVK apres INR trop bas).
     *
     * @throws TreatmentNotFoundException si le traitement n'existe pas dans le bilan
     * @throws TreatmentAlreadyStoppedException si le traitement est deja arrete
     * @throws IdenticalPosologyException si la nouvelle posologie est identique a l'actuelle
     */
    public function modifyPosology(TreatmentId $treatmentId, Posology $newPosology, ModificationReason $reason, UserId $modifiedBy): void
    {
        $treatment = $this->findTreatmentById($treatmentId);

        if ($treatment === null) {
            throw TreatmentNotFoundException::forTreatmentId($treatmentId);
        }

        if (!$treatment->isActive()) {
            throw TreatmentAlreadyStoppedException::forTreatmentId($treatmentId);
        }

        if ($treatment->posology()->equals($newPosology)) {
            throw IdenticalPosologyException::forTreatmentId($treatmentId);
        }

        $this->recordThat(new TreatmentModified(
            $this->patientId,
            $treatmentId,
            $treatment->posology(),
            $newPosology,
            $reason,
            $modifiedBy,
        ));
    }

    /**
     * Retourne les traitements actuellement actifs.
     *
     * @return array<int, Treatment>
     */
    public function activeTreatments(): array
    {
        return array_values(
            array_filter(
                $this->treatments,
                static fn (Treatment $treatment): bool => $treatment->isActive(),
            ),
        );
    }

    /**
     * Applique la creation du bilan — initialise le patientId.
     */
    protected function applyTherapeuticRecordCreated(TherapeuticRecordCreated $event): void
    {
        $this->patientId = $event->patientId();
    }

    /**
     * Applique l'evenement TreatmentAdded — ajoute le traitement a la collection interne.
     */
    protected function applyTreatmentAdded(TreatmentAdded $event): void
    {
        $this->treatments[] = new Treatment(
            $event->treatmentId(),
            $event->drugReference(),
            $event->posology(),
            TreatmentStatus::Active,
        );
    }

    /**
     * Applique l'evenement TreatmentStopped — remplace le traitement par une copie avec statut Stopped.
     *
     * Le Treatment etant final readonly, on ne peut pas muter ses proprietes.
     * On remplace donc l'instance dans la collection par une nouvelle via withStatus().
     */
    protected function applyTreatmentStopped(TreatmentStopped $event): void
    {
        foreach ($this->treatments as $index => $treatment) {
            if ($treatment->id()->equals($event->treatmentId())) {
                $this->treatments[$index] = $treatment->withStatus(TreatmentStatus::Stopped);

                return;
            }
        }
    }

    /**
     * Applique l'evenement TreatmentModified — remplace le traitement par une copie avec la nouvelle posologie.
     *
     * Le Treatment etant final readonly, on remplace l'instance dans la collection
     * par une nouvelle via withPosology().
     */
    protected function applyTreatmentModified(TreatmentModified $event): void
    {
        foreach ($this->treatments as $index => $treatment) {
            if ($treatment->id()->equals($event->treatmentId())) {
                $this->treatments[$index] = $treatment->withPosology($event->newPosology());

                return;
            }
        }
    }

    /**
     * Recherche un traitement par son identifiant dans la collection.
     */
    private function findTreatmentById(TreatmentId $treatmentId): ?Treatment
    {
        foreach ($this->treatments as $treatment) {
            if ($treatment->id()->equals($treatmentId)) {
                return $treatment;
            }
        }

        return null;
    }

    /**
     * Invariant : pas de doublon de medicament actif (meme CISCode).
     *
     * @throws DuplicateTreatmentException
     */
    private function guardAgainstDuplicateActiveDrug(DrugReference $drug): void
    {
        foreach ($this->activeTreatments() as $treatment) {
            if ($treatment->drug()->cisCode()->equals($drug->cisCode())) {
                throw DuplicateTreatmentException::forDrug($drug->cisCode());
            }
        }
    }
}
