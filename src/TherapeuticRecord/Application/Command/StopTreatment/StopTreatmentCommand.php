<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Application\Command\StopTreatment;

use App\SharedKernel\Application\Command\Command;

final readonly class StopTreatmentCommand implements Command
{
    public function __construct(
        public string $patientId,
        public string $treatmentId,
        public string $reason,
        public string $stoppedBy,
    ) {
    }
}
