<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Application\Command\StopTreatment;

use App\SharedKernel\Application\Command\CommandHandler;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\Domain\UserId;
use App\TherapeuticRecord\Domain\Model\StopReason;
use App\TherapeuticRecord\Domain\Model\TreatmentId;
use App\TherapeuticRecord\Domain\Port\PatientTherapeuticRecordRepository;

final readonly class StopTreatmentHandler implements CommandHandler
{
    public function __construct(
        private PatientTherapeuticRecordRepository $repository,
    ) {
    }

    public function __invoke(StopTreatmentCommand $command): void
    {
        $patientId = PatientId::fromString($command->patientId);
        $record = $this->repository->ofId($patientId);

        if ($record === null) {
            throw new \DomainException(
                sprintf('Aucun bilan therapeutique pour le patient %s.', $command->patientId),
            );
        }

        $record->stopTreatment(
            TreatmentId::fromString($command->treatmentId),
            StopReason::fromString($command->reason),
            UserId::fromString($command->stoppedBy),
        );

        $this->repository->save($record);
    }
}
