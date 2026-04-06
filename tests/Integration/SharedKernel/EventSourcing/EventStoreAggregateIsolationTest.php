<?php

declare(strict_types=1);

namespace App\Tests\Integration\SharedKernel\EventSourcing;

use App\InteractionAnalysis\Domain\Event\InteractionAnalysisCompleted;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\EventStore;
use App\SharedKernel\EventSourcing\EventStream;
use App\TherapeuticRecord\Domain\Event\TherapeuticRecordCreated;
use App\TherapeuticRecord\Domain\Event\TreatmentAdded;
use App\Tests\Mother\DrugReferenceMother;
use App\Tests\Mother\PosologyMother;
use App\TherapeuticRecord\Domain\Model\TreatmentId;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Verifie que deux Aggregates partageant le meme identifiant (PatientId)
 * sont correctement isoles par aggregate_type dans l'EventStore.
 */
final class EventStoreAggregateIsolationTest extends KernelTestCase
{
    private EventStore $eventStore;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $eventStore = $container->get(EventStore::class);
        $connection = $container->get('doctrine.dbal.default_connection');

        \assert($eventStore instanceof EventStore);
        \assert($connection instanceof Connection);

        $this->eventStore = $eventStore;

        $connection->executeStatement('TRUNCATE TABLE event_store RESTART IDENTITY');
    }

    #[Test]
    public function two_aggregates_with_same_id_are_isolated_by_type(): void
    {
        $patientId = PatientId::generate();

        // Append events pour PatientTherapeuticRecord
        $this->eventStore->append(
            $patientId->toString(),
            'PatientTherapeuticRecord',
            new EventStream([
                new TherapeuticRecordCreated($patientId),
                new TreatmentAdded(
                    $patientId,
                    TreatmentId::generate(),
                    DrugReferenceMother::warfarine(),
                    PosologyMother::warfarine(),
                ),
            ]),
            expectedVersion: 0,
        );

        // Append events pour PatientInteractionReport (meme PatientId)
        $this->eventStore->append(
            $patientId->toString(),
            'PatientInteractionReport',
            new EventStream([
                new InteractionAnalysisCompleted(
                    $patientId,
                    interactionCount: 0,
                    maxSeverity: null,
                    analyzedAt: new \DateTimeImmutable(),
                    detectedInteractions: [],
                ),
            ]),
            expectedVersion: 0,
        );

        // Load PatientTherapeuticRecord — ne doit contenir que ses 2 events
        $therapeuticStream = $this->eventStore->load($patientId->toString(), 'PatientTherapeuticRecord');
        self::assertCount(2, $therapeuticStream);

        $therapeuticEvents = iterator_to_array($therapeuticStream);
        self::assertInstanceOf(TherapeuticRecordCreated::class, $therapeuticEvents[0]);
        self::assertInstanceOf(TreatmentAdded::class, $therapeuticEvents[1]);

        // Load PatientInteractionReport — ne doit contenir que son 1 event
        $interactionStream = $this->eventStore->load($patientId->toString(), 'PatientInteractionReport');
        self::assertCount(1, $interactionStream);

        $interactionEvents = iterator_to_array($interactionStream);
        self::assertInstanceOf(InteractionAnalysisCompleted::class, $interactionEvents[0]);
    }

    #[Test]
    public function load_with_wrong_type_returns_empty_stream(): void
    {
        $patientId = PatientId::generate();

        $this->eventStore->append(
            $patientId->toString(),
            'PatientTherapeuticRecord',
            new EventStream([new TherapeuticRecordCreated($patientId)]),
            expectedVersion: 0,
        );

        // Charger avec un type different — doit retourner un stream vide
        $stream = $this->eventStore->load($patientId->toString(), 'PatientInteractionReport');
        self::assertCount(0, $stream);
    }
}
