<?php

declare(strict_types=1);

namespace App\Tests\Mother;

use App\TherapeuticRecord\Domain\Model\PatientTherapeuticRecord;
use App\TherapeuticRecord\Domain\Model\TreatmentId;

/**
 * DTO de test encapsulant un bilan therapeutique et les identifiants de traitements
 * crees lors de la construction du fixture.
 *
 * Permet aux tests de referencer les TreatmentId pour les operations
 * comme stopTreatment() sans casser l'encapsulation de l'Aggregate.
 */
final readonly class PatientTherapeuticRecordFixture
{
    /**
     * @param array<string, TreatmentId> $treatmentIds Cle = nom du medicament (ex: 'warfarine')
     */
    public function __construct(
        public PatientTherapeuticRecord $record,
        public array $treatmentIds,
    ) {
    }
}
