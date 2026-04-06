<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Application\Query\GetActiveTreatments;

use App\SharedKernel\Application\Query\Query;

final readonly class GetActiveTreatmentsQuery implements Query
{
    public function __construct(
        public string $patientId,
    ) {
    }
}
