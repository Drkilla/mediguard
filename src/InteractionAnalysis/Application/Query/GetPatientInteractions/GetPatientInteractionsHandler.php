<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Application\Query\GetPatientInteractions;

use App\InteractionAnalysis\Domain\Port\InteractionReportRepositoryInterface;
use App\SharedKernel\Application\Query\QueryHandler;
use App\SharedKernel\Domain\PatientId;
use App\UI\Http\ReadModel\InteractionReadModel;

final readonly class GetPatientInteractionsHandler implements QueryHandler
{
    public function __construct(
        private InteractionReportRepositoryInterface $repository,
    ) {
    }

    /**
     * @return list<InteractionReadModel>
     */
    public function __invoke(GetPatientInteractionsQuery $query): array
    {
        $report = $this->repository->ofPatientId(PatientId::fromString($query->patientId));

        if ($report === null) {
            return [];
        }

        $result = [];

        foreach ($report->detectedInteractions() as $interaction) {
            $result[] = new InteractionReadModel(
                substanceA: $interaction->substanceA,
                substanceB: $interaction->substanceB,
                severity: $interaction->severity->value,
                clinicalRisk: $interaction->clinicalRisk,
                mechanism: $interaction->mechanism,
                recommendation: $interaction->recommendation,
                matchType: $interaction->matchType->value,
            );
        }

        return $result;
    }
}
