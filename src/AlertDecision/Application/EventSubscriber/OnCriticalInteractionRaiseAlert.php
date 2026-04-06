<?php

declare(strict_types=1);

namespace App\AlertDecision\Application\EventSubscriber;

use App\AlertDecision\Application\Command\RaiseAlert\RaiseAlertCommand;
use App\InteractionAnalysis\Domain\Event\CriticalInteractionDetected;
use App\InteractionAnalysis\Domain\Event\NewCriticalInteractionFound;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler(bus: 'event.bus', handles: CriticalInteractionDetected::class, method: 'onCriticalInteractionDetected')]
#[AsMessageHandler(bus: 'event.bus', handles: NewCriticalInteractionFound::class, method: 'onNewCriticalInteractionFound')]
final readonly class OnCriticalInteractionRaiseAlert
{
    public function __construct(
        private MessageBusInterface $commandBus,
    ) {}

    public function onCriticalInteractionDetected(CriticalInteractionDetected $event): void
    {
        $this->commandBus->dispatch(new RaiseAlertCommand(
            $event->patientId()->toString(),
            $event->substanceA(),
            $event->substanceB(),
            $event->severity()->value,
            $event->clinicalRisk(),
        ));
    }

    public function onNewCriticalInteractionFound(NewCriticalInteractionFound $event): void
    {
        $this->commandBus->dispatch(new RaiseAlertCommand(
            $event->patientId()->toString(),
            $event->substanceA(),
            $event->substanceB(),
            $event->severity()->value,
            $event->clinicalRisk(),
        ));
    }
}
