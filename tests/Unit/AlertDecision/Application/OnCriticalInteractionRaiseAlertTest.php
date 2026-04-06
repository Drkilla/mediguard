<?php

declare(strict_types=1);

namespace App\Tests\Unit\AlertDecision\Application;

use App\AlertDecision\Application\Command\RaiseAlert\RaiseAlertCommand;
use App\AlertDecision\Application\EventSubscriber\OnCriticalInteractionRaiseAlert;
use App\DrugCatalog\Domain\Model\Severity;
use App\InteractionAnalysis\Domain\Event\CriticalInteractionDetected;
use App\InteractionAnalysis\Domain\Event\NewCriticalInteractionFound;
use App\SharedKernel\Domain\PatientId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class OnCriticalInteractionRaiseAlertTest extends TestCase
{
    private SpyAlertCommandBus $commandBus;
    private OnCriticalInteractionRaiseAlert $subscriber;

    protected function setUp(): void
    {
        $this->commandBus = new SpyAlertCommandBus();
        $this->subscriber = new OnCriticalInteractionRaiseAlert($this->commandBus);
    }

    #[Test]
    public function it_dispatches_raise_alert_command_on_critical_interaction(): void
    {
        // Given
        $patientId = PatientId::generate();
        $event = new CriticalInteractionDetected(
            $patientId,
            'warfarine',
            'fluconazole',
            Severity::CI,
            'Hemorragie potentiellement fatale par inhibition du CYP2C9',
        );

        // When
        $this->subscriber->onCriticalInteractionDetected($event);

        // Then
        $dispatched = $this->commandBus->dispatchedMessages();
        self::assertCount(1, $dispatched);
        self::assertInstanceOf(RaiseAlertCommand::class, $dispatched[0]);
    }

    #[Test]
    public function it_maps_event_data_to_command_correctly(): void
    {
        // Given
        $patientId = PatientId::generate();
        $event = new CriticalInteractionDetected(
            $patientId,
            'warfarine',
            'fluconazole',
            Severity::CI,
            'Hemorragie potentiellement fatale par inhibition du CYP2C9',
        );

        // When
        $this->subscriber->onCriticalInteractionDetected($event);

        // Then
        $dispatched = $this->commandBus->dispatchedMessages();
        self::assertCount(1, $dispatched);

        $command = $dispatched[0];
        \assert($command instanceof RaiseAlertCommand);

        self::assertSame($patientId->toString(), $command->patientId);
        self::assertSame('warfarine', $command->substanceA);
        self::assertSame('fluconazole', $command->substanceB);
        self::assertSame('CI', $command->severity);
        self::assertSame('Hemorragie potentiellement fatale par inhibition du CYP2C9', $command->clinicalRisk);
    }

    #[Test]
    public function it_dispatches_for_ad_severity_too(): void
    {
        // Given
        $patientId = PatientId::generate();
        $event = new CriticalInteractionDetected(
            $patientId,
            'warfarine',
            'fluconazole',
            Severity::AD,
            'Risque hemorragique majore necessitant une surveillance renforcee',
        );

        // When
        $this->subscriber->onCriticalInteractionDetected($event);

        // Then
        $dispatched = $this->commandBus->dispatchedMessages();
        self::assertCount(1, $dispatched);

        $command = $dispatched[0];
        \assert($command instanceof RaiseAlertCommand);

        self::assertSame('AD', $command->severity);
    }

    #[Test]
    public function it_dispatches_raise_alert_on_new_critical_interaction_found(): void
    {
        $patientId = PatientId::generate();
        $event = new NewCriticalInteractionFound(
            $patientId,
            'DOMPÉRIDONE',
            'FLUCONAZOLE',
            Severity::CI,
            'Risque majore de troubles du rythme ventriculaire',
        );

        $this->subscriber->onNewCriticalInteractionFound($event);

        $dispatched = $this->commandBus->dispatchedMessages();
        self::assertCount(1, $dispatched);

        $command = $dispatched[0];
        \assert($command instanceof RaiseAlertCommand);
        self::assertSame($patientId->toString(), $command->patientId);
        self::assertSame('DOMPÉRIDONE', $command->substanceA);
        self::assertSame('FLUCONAZOLE', $command->substanceB);
        self::assertSame('CI', $command->severity);
        self::assertSame('Risque majore de troubles du rythme ventriculaire', $command->clinicalRisk);
    }
}

// -----------------------------------------------------------------------
// Spy — capture les messages dispatches sur le command bus
// -----------------------------------------------------------------------

/**
 * @internal Test double — spy MessageBus capturant les commandes dispatchees
 */
final class SpyAlertCommandBus implements MessageBusInterface
{
    /** @var list<object> */
    private array $dispatched = [];

    public function dispatch(object $message, array $stamps = []): Envelope
    {
        $this->dispatched[] = $message;

        return new Envelope($message);
    }

    /**
     * @return list<object>
     */
    public function dispatchedMessages(): array
    {
        return $this->dispatched;
    }
}
