<?php

declare(strict_types=1);

namespace App\AlertDecision\Application\Command\OverrideAlert;

use App\AlertDecision\Domain\Model\AlertId;
use App\AlertDecision\Domain\Model\Justification;
use App\AlertDecision\Domain\Port\AlertRepositoryInterface;
use App\SharedKernel\Application\Command\CommandHandler;
use App\SharedKernel\Domain\UserId;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class OverrideAlertHandler implements CommandHandler
{
    public function __construct(
        private AlertRepositoryInterface $alertRepository,
    ) {
    }

    public function __invoke(OverrideAlertCommand $command): void
    {
        $alertId = AlertId::fromString($command->alertId);

        $alert = $this->alertRepository->ofId($alertId);

        if (null === $alert) {
            throw new \RuntimeException(sprintf('Alert %s not found.', $command->alertId));
        }

        $alert->override(
            UserId::fromString($command->userId),
            Justification::fromString($command->justification),
        );

        $this->alertRepository->save($alert);
    }
}
