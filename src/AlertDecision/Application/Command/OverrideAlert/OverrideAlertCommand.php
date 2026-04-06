<?php

declare(strict_types=1);

namespace App\AlertDecision\Application\Command\OverrideAlert;

use App\SharedKernel\Application\Command\Command;

final readonly class OverrideAlertCommand implements Command
{
    public function __construct(
        public string $alertId,
        public string $userId,
        public string $justification,
    ) {
    }
}
