<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Application\Query\GetPatientInteractions;

use App\SharedKernel\Application\Query\Query;

final readonly class GetPatientInteractionsQuery implements Query
{
    public function __construct(
        public string $patientId,
    ) {
    }
}
