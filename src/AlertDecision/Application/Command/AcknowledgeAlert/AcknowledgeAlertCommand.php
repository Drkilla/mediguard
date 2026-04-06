<?php

declare(strict_types=1);

namespace App\AlertDecision\Application\Command\AcknowledgeAlert;

use App\SharedKernel\Application\Command\Command;

final readonly class AcknowledgeAlertCommand implements Command
{
    public function __construct(
        public string $alertId,
        public string $userId,
    ) {
    }
}
