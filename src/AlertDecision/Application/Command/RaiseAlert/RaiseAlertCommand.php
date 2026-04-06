<?php

declare(strict_types=1);

namespace App\AlertDecision\Application\Command\RaiseAlert;

use App\SharedKernel\Application\Command\Command;

final readonly class RaiseAlertCommand implements Command
{
    public function __construct(
        public string $patientId,
        public string $substanceA,
        public string $substanceB,
        public string $severity,
        public string $clinicalRisk,
    ) {}
}
