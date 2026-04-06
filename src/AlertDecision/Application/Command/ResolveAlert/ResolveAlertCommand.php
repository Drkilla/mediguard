<?php

declare(strict_types=1);

namespace App\AlertDecision\Application\Command\ResolveAlert;

use App\SharedKernel\Application\Command\Command;

final readonly class ResolveAlertCommand implements Command
{
    public function __construct(
        public string $alertId,
        public string $userId,
    ) {
    }
}
