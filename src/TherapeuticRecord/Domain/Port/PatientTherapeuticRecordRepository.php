<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Port;

use App\SharedKernel\Domain\PatientId;
use App\TherapeuticRecord\Domain\Model\PatientTherapeuticRecord;

/**
 * Port de persistence de l'Aggregate PatientTherapeuticRecord.
 *
 * Contrat abstrait : l'implementation concrete delegue a l'Event Store.
 */
interface PatientTherapeuticRecordRepository
{
    /**
     * Persiste les evenements non commites de l'agregat.
     *
     * @throws \App\SharedKernel\EventSourcing\ConcurrencyException si l'agregat a ete modifie entre-temps
     */
    public function save(PatientTherapeuticRecord $record): void;

    /**
     * Reconstitue l'agregat depuis son flux d'evenements.
     *
     * Retourne null si aucun bilan n'existe pour ce patient.
     */
    public function ofId(PatientId $patientId): ?PatientTherapeuticRecord;
}
