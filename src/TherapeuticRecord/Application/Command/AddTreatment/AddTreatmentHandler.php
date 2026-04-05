<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Application\Command\AddTreatment;

use App\SharedKernel\Application\Command\CommandHandler;
use App\SharedKernel\Domain\ActiveSubstance;
use App\SharedKernel\Domain\CISCode;
use App\SharedKernel\Domain\PatientId;
use App\TherapeuticRecord\Domain\Model\DrugReference;
use App\TherapeuticRecord\Domain\Model\PatientTherapeuticRecord;
use App\TherapeuticRecord\Domain\Model\Posology;
use App\TherapeuticRecord\Domain\Model\TreatmentId;
use App\TherapeuticRecord\Domain\Port\PatientTherapeuticRecordRepository;

/**
 * Handler de la commande AddTreatmentCommand.
 *
 * Reconstruit les Value Objects depuis les primitives de la commande,
 * charge (ou auto-cree) le PatientTherapeuticRecord, applique la mutation
 * et persiste via le repository. Les DomainEvents sont publies sur
 * event.bus par le repository (ADR 0001).
 *
 * Auto-creation lazy : si le patient n'a pas encore de bilan therapeutique,
 * il est cree a la volee lors de son premier traitement. Le client n'a donc
 * qu'une seule commande a envoyer.
 */
final readonly class AddTreatmentHandler implements CommandHandler
{
    public function __construct(
        private PatientTherapeuticRecordRepository $repository,
    ) {
    }

    public function __invoke(AddTreatmentCommand $command): void
    {
        $patientId = PatientId::fromString($command->patientId);
        $treatmentId = TreatmentId::fromString($command->treatmentId);

        $substances = array_map(
            static fn (string $name): ActiveSubstance => ActiveSubstance::fromString($name),
            $command->activeSubstances,
        );

        $drug = DrugReference::create(
            CISCode::fromString($command->drugCisCode),
            $command->drugDenomination,
            ...$substances,
        );

        $posology = Posology::create(
            $command->posologyDose,
            $command->posologyFrequency,
            $command->posologyRoute,
        );

        $record = $this->repository->ofId($patientId)
            ?? PatientTherapeuticRecord::create($patientId);

        $record->addTreatment($treatmentId, $drug, $posology);

        $this->repository->save($record);
    }
}
