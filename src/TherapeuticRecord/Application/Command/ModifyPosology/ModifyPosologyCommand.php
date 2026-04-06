<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Application\Command\ModifyPosology;

use App\SharedKernel\Application\Command\Command;

final readonly class ModifyPosologyCommand implements Command
{
    public function __construct(
        public string $patientId,
        public string $treatmentId,
        public string $dose,
        public string $frequency,
        public string $route,
        public string $reason,
        public string $modifiedBy,
    ) {
    }
}
