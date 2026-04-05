<?php

declare(strict_types=1);

namespace App\Tests\Mother;

use App\SharedKernel\Domain\PatientId;
use App\TherapeuticRecord\Domain\Model\PatientTherapeuticRecord;
use App\TherapeuticRecord\Domain\Model\TreatmentId;

/**
 * Object Mother pour PatientTherapeuticRecord.
 *
 * Fournit des bilans therapeutiques preconfigures pour les tests.
 * Chaque factory flush les events pour isoler les assertions du test appelant.
 */
final class PatientTherapeuticRecordMother
{
    /** Bilan therapeutique vide — aucun traitement actif, events flushed */
    public static function empty(?PatientId $patientId = null): PatientTherapeuticRecord
    {
        $record = PatientTherapeuticRecord::create(
            $patientId ?? PatientId::generate(),
        );

        $record->flushEvents();

        return $record;
    }

    /** Bilan avec Warfarine active — un traitement, events flushed */
    public static function withWarfarine(?PatientId $patientId = null): PatientTherapeuticRecord
    {
        $record = PatientTherapeuticRecord::create(
            $patientId ?? PatientId::generate(),
        );

        $record->addTreatment(
            TreatmentId::generate(),
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(),
        );

        $record->flushEvents();

        return $record;
    }

    /**
     * Bilan avec Warfarine + Paracetamol actifs — events flushed.
     *
     * Retourne un PatientTherapeuticRecordFixture contenant le record
     * et les TreatmentId pour pouvoir les referencer dans stopTreatment().
     */
    public static function withWarfarineAndParacetamol(?PatientId $patientId = null): PatientTherapeuticRecordFixture
    {
        $record = PatientTherapeuticRecord::create(
            $patientId ?? PatientId::generate(),
        );

        $warfarineId = TreatmentId::generate();
        $paracetamolId = TreatmentId::generate();

        $record->addTreatment(
            $warfarineId,
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(),
        );

        $record->addTreatment(
            $paracetamolId,
            DrugReferenceMother::paracetamol(),
            PosologyMother::paracetamol(),
        );

        $record->flushEvents();

        return new PatientTherapeuticRecordFixture(
            $record,
            [
                'warfarine' => $warfarineId,
                'paracetamol' => $paracetamolId,
            ],
        );
    }
}
