<?php

declare(strict_types=1);

namespace App\AlertDecision\Application\Query\GetPatientAlerts;

use App\SharedKernel\Application\Query\Query;

final readonly class GetPatientAlertsQuery implements Query
{
    public function __construct(
        public string $patientId,
    ) {
    }
}
