<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Application\EventSubscriber;

use App\InteractionAnalysis\Application\Command\AnalyzePatientInteractions\AnalyzePatientInteractionsCommand;
use App\SharedKernel\Domain\PatientId;
use App\TherapeuticRecord\Domain\Event\TreatmentAdded;
use App\TherapeuticRecord\Domain\Event\TreatmentModified;
use App\TherapeuticRecord\Domain\Event\TreatmentStopped;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Souscripteur evenementiel : tout changement de traitement declenche une re-analyse.
 *
 * Ecoute les Domain Events du Bounded Context Therapeutic Record
 * (TreatmentAdded, TreatmentModified, TreatmentStopped) et dispatch
 * une commande AnalyzePatientInteractions sur le command.bus.
 *
 * Ce subscriber assure le couplage faible entre Therapeutic Record
 * et Interaction Analysis via les evenements de domaine.
 */
#[AsMessageHandler(bus: 'event.bus', handles: TreatmentAdded::class, method: 'onTreatmentAdded')]
#[AsMessageHandler(bus: 'event.bus', handles: TreatmentModified::class, method: 'onTreatmentModified')]
#[AsMessageHandler(bus: 'event.bus', handles: TreatmentStopped::class, method: 'onTreatmentStopped')]
final readonly class OnTreatmentChangedTriggerAnalysis
{
    public function __construct(
        private MessageBusInterface $commandBus,
    ) {
    }

    public function onTreatmentAdded(TreatmentAdded $event): void
    {
        $this->dispatchAnalysis($event->patientId());
    }

    public function onTreatmentModified(TreatmentModified $event): void
    {
        $this->dispatchAnalysis($event->patientId());
    }

    public function onTreatmentStopped(TreatmentStopped $event): void
    {
        $this->dispatchAnalysis($event->patientId());
    }

    private function dispatchAnalysis(PatientId $patientId): void
    {
        $this->commandBus->dispatch(new AnalyzePatientInteractionsCommand($patientId->toString()));
    }
}
