<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Application\Query\GetActiveTreatments;

use App\SharedKernel\Application\Query\QueryHandler;
use App\SharedKernel\Domain\PatientId;
use App\TherapeuticRecord\Domain\Port\PatientTherapeuticRecordRepository;
use App\UI\Http\ReadModel\TreatmentReadModel;

final readonly class GetActiveTreatmentsHandler implements QueryHandler
{
    public function __construct(
        private PatientTherapeuticRecordRepository $repository,
    ) {
    }

    /**
     * @return list<TreatmentReadModel>
     */
    public function __invoke(GetActiveTreatmentsQuery $query): array
    {
        $record = $this->repository->ofId(PatientId::fromString($query->patientId));

        if ($record === null) {
            return [];
        }

        $result = [];

        foreach ($record->activeTreatments() as $treatment) {
            $result[] = new TreatmentReadModel(
                treatmentId: $treatment->id()->toString(),
                cisCode: $treatment->drug()->cisCode()->toString(),
                denomination: $treatment->drug()->denomination(),
                activeSubstances: array_values(array_map(
                    static fn ($s) => $s->name(),
                    $treatment->drug()->activeSubstances(),
                )),
                dose: $treatment->posology()->dose(),
                frequency: $treatment->posology()->frequency(),
                route: $treatment->posology()->route(),
                status: $treatment->status()->value,
            );
        }

        return $result;
    }
}
