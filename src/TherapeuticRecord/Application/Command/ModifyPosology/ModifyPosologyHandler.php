<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Application\Command\ModifyPosology;

use App\SharedKernel\Application\Command\CommandHandler;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\Domain\UserId;
use App\TherapeuticRecord\Domain\Model\ModificationReason;
use App\TherapeuticRecord\Domain\Model\Posology;
use App\TherapeuticRecord\Domain\Model\TreatmentId;
use App\TherapeuticRecord\Domain\Port\PatientTherapeuticRecordRepository;

final readonly class ModifyPosologyHandler implements CommandHandler
{
    public function __construct(
        private PatientTherapeuticRecordRepository $repository,
    ) {
    }

    public function __invoke(ModifyPosologyCommand $command): void
    {
        $patientId = PatientId::fromString($command->patientId);
        $record = $this->repository->ofId($patientId);

        if ($record === null) {
            throw new \DomainException(
                sprintf('Aucun bilan therapeutique pour le patient %s.', $command->patientId),
            );
        }

        $record->modifyPosology(
            TreatmentId::fromString($command->treatmentId),
            Posology::create($command->dose, $command->frequency, $command->route),
            ModificationReason::fromString($command->reason),
            UserId::fromString($command->modifiedBy),
        );

        $this->repository->save($record);
    }
}
