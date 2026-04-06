<?php

declare(strict_types=1);

namespace App\AlertDecision\Application\Command\RaiseAlert;

use App\AlertDecision\Domain\Model\AlertId;
use App\AlertDecision\Domain\Model\ClinicalAlert;
use App\AlertDecision\Domain\Port\AlertRepositoryInterface;
use App\DrugCatalog\Domain\Model\Severity;
use App\SharedKernel\Application\Command\CommandHandler;
use App\SharedKernel\Domain\PatientId;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class RaiseAlertHandler implements CommandHandler
{
    public function __construct(
        private AlertRepositoryInterface $alertRepository,
    ) {}

    public function __invoke(RaiseAlertCommand $command): void
    {
        $alert = ClinicalAlert::raise(
            AlertId::generate(),
            PatientId::fromString($command->patientId),
            $command->substanceA,
            $command->substanceB,
            Severity::from($command->severity),
            $command->clinicalRisk,
        );

        $this->alertRepository->save($alert);
    }
}
