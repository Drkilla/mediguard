<?php

declare(strict_types=1);

namespace App\Tests\Unit\InteractionAnalysis\Application;

use App\InteractionAnalysis\Application\Command\AnalyzePatientInteractions\AnalyzePatientInteractionsCommand;
use App\InteractionAnalysis\Application\EventSubscriber\OnTreatmentChangedTriggerAnalysis;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\Domain\UserId;
use App\Tests\Mother\DrugReferenceMother;
use App\Tests\Mother\PosologyMother;
use App\TherapeuticRecord\Domain\Event\TreatmentAdded;
use App\TherapeuticRecord\Domain\Event\TreatmentModified;
use App\TherapeuticRecord\Domain\Event\TreatmentStopped;
use App\TherapeuticRecord\Domain\Model\ModificationReason;
use App\TherapeuticRecord\Domain\Model\StopReason;
use App\TherapeuticRecord\Domain\Model\TreatmentId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class OnTreatmentChangedTriggerAnalysisTest extends TestCase
{
    private SpyCommandBus $commandBus;
    private OnTreatmentChangedTriggerAnalysis $subscriber;

    protected function setUp(): void
    {
        $this->commandBus = new SpyCommandBus();
        $this->subscriber = new OnTreatmentChangedTriggerAnalysis($this->commandBus);
    }

    #[Test]
    public function it_dispatches_analyze_command_when_treatment_added(): void
    {
        // Given
        $patientId = PatientId::generate();
        $event = new TreatmentAdded(
            $patientId,
            TreatmentId::generate(),
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(),
        );

        // When
        $this->subscriber->onTreatmentAdded($event);

        // Then
        $dispatched = $this->commandBus->dispatchedMessages();
        self::assertCount(1, $dispatched);
        self::assertInstanceOf(AnalyzePatientInteractionsCommand::class, $dispatched[0]);
        self::assertSame($patientId->toString(), $dispatched[0]->patientId);
    }

    #[Test]
    public function it_dispatches_analyze_command_when_treatment_stopped(): void
    {
        // Given
        $patientId = PatientId::generate();
        $event = new TreatmentStopped(
            $patientId,
            TreatmentId::generate(),
            StopReason::fromString('Effet indesirable hepatique severe'),
            UserId::generate(),
        );

        // When
        $this->subscriber->onTreatmentStopped($event);

        // Then
        $dispatched = $this->commandBus->dispatchedMessages();
        self::assertCount(1, $dispatched);
        self::assertInstanceOf(AnalyzePatientInteractionsCommand::class, $dispatched[0]);
        self::assertSame($patientId->toString(), $dispatched[0]->patientId);
    }

    #[Test]
    public function it_dispatches_analyze_command_when_treatment_modified(): void
    {
        // Given
        $patientId = PatientId::generate();
        $event = new TreatmentModified(
            $patientId,
            TreatmentId::generate(),
            PosologyMother::warfarine(),
            PosologyMother::warfarineAugmentee(),
            ModificationReason::fromString('Augmentation dose suite INR trop bas'),
            UserId::generate(),
        );

        // When
        $this->subscriber->onTreatmentModified($event);

        // Then
        $dispatched = $this->commandBus->dispatchedMessages();
        self::assertCount(1, $dispatched);
        self::assertInstanceOf(AnalyzePatientInteractionsCommand::class, $dispatched[0]);
        self::assertSame($patientId->toString(), $dispatched[0]->patientId);
    }

    #[Test]
    public function it_dispatches_command_with_correct_patient_id(): void
    {
        // Given — deux evenements pour deux patients differents
        $patientA = PatientId::generate();
        $patientB = PatientId::generate();

        $eventA = new TreatmentAdded(
            $patientA,
            TreatmentId::generate(),
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(),
        );

        $eventB = new TreatmentAdded(
            $patientB,
            TreatmentId::generate(),
            DrugReferenceMother::fluconazole(),
            PosologyMother::fluconazole(),
        );

        // When
        $this->subscriber->onTreatmentAdded($eventA);
        $this->subscriber->onTreatmentAdded($eventB);

        // Then — chaque commande pointe vers le bon patientId
        $dispatched = $this->commandBus->dispatchedMessages();
        self::assertCount(2, $dispatched);
        self::assertSame($patientA->toString(), $dispatched[0]->patientId);
        self::assertSame($patientB->toString(), $dispatched[1]->patientId);
    }
}

// -----------------------------------------------------------------------
// Spy — captures les messages dispatches sur le command bus
// -----------------------------------------------------------------------

/**
 * @internal Test double — spy MessageBus capturant les commandes dispatchees
 */
final class SpyCommandBus implements MessageBusInterface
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
