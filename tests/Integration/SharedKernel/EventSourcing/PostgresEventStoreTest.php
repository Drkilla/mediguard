<?php

declare(strict_types=1);

namespace App\Tests\Integration\SharedKernel\EventSourcing;

use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\ConcurrencyException;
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

final class PostgresEventStoreTest extends KernelTestCase
{
    private EventStore $eventStore;
    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $eventStore = $container->get(EventStore::class);
        $connection = $container->get('doctrine.dbal.default_connection');

        \assert($eventStore instanceof EventStore);
        \assert($connection instanceof Connection);

        $this->eventStore = $eventStore;
        $this->connection = $connection;

        $this->connection->executeStatement('TRUNCATE TABLE event_store RESTART IDENTITY');
    }

    #[Test]
    public function it_persists_and_reloads_events_in_order(): void
    {
        $patientId = PatientId::generate();
        $treatmentId = TreatmentId::generate();

        $created = new TherapeuticRecordCreated($patientId);
        $added = new TreatmentAdded(
            $patientId,
            $treatmentId,
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(),
        );

        $this->eventStore->append(
            $patientId->toString(),
            'PatientTherapeuticRecord',
            new EventStream([$created, $added]),
            expectedVersion: 0,
        );

        $stream = $this->eventStore->load($patientId->toString(), 'PatientTherapeuticRecord');
        $events = iterator_to_array($stream);

        self::assertCount(2, $stream);
        self::assertInstanceOf(TherapeuticRecordCreated::class, $events[0]);
        self::assertInstanceOf(TreatmentAdded::class, $events[1]);
        self::assertTrue($events[1]->patientId()->equals($patientId));
        self::assertTrue($events[1]->treatmentId()->equals($treatmentId));
        self::assertSame('COUMADINE 5 mg, comprime secable', $events[1]->drugReference()->denomination());
    }

    #[Test]
    public function it_returns_empty_stream_for_unknown_aggregate(): void
    {
        $unknownId = PatientId::generate()->toString();

        $stream = $this->eventStore->load($unknownId, 'PatientTherapeuticRecord');

        self::assertCount(0, $stream);
    }

    #[Test]
    public function it_throws_concurrency_exception_on_version_mismatch(): void
    {
        $patientId = PatientId::generate();

        $this->eventStore->append(
            $patientId->toString(),
            'PatientTherapeuticRecord',
            new EventStream([new TherapeuticRecordCreated($patientId)]),
            expectedVersion: 0,
        );

        // Tentative d'append avec la mauvaise version attendue
        $this->expectException(ConcurrencyException::class);

        $this->eventStore->append(
            $patientId->toString(),
            'PatientTherapeuticRecord',
            new EventStream([new TherapeuticRecordCreated($patientId)]),
            expectedVersion: 0, // devrait etre 1
        );
    }

    #[Test]
    public function it_appends_events_with_incrementing_versions(): void
    {
        $patientId = PatientId::generate();

        $this->eventStore->append(
            $patientId->toString(),
            'PatientTherapeuticRecord',
            new EventStream([new TherapeuticRecordCreated($patientId)]),
            expectedVersion: 0,
        );

        $this->eventStore->append(
            $patientId->toString(),
            'PatientTherapeuticRecord',
            new EventStream([
                new TreatmentAdded(
                    $patientId,
                    TreatmentId::generate(),
                    DrugReferenceMother::warfarine(),
                    PosologyMother::warfarine(),
                ),
            ]),
            expectedVersion: 1,
        );

        $versions = $this->connection
            ->executeQuery(
                'SELECT event_version FROM event_store WHERE aggregate_id = :id ORDER BY event_version ASC',
                ['id' => $patientId->toString()],
            )
            ->fetchFirstColumn();

        self::assertSame([1, 2], array_map('intval', $versions));
    }

    #[Test]
    public function it_preserves_occurred_on_timestamp(): void
    {
        $patientId = PatientId::generate();
        $event = new TherapeuticRecordCreated($patientId);
        $originalTimestamp = $event->occurredOn();

        $this->eventStore->append(
            $patientId->toString(),
            'PatientTherapeuticRecord',
            new EventStream([$event]),
            expectedVersion: 0,
        );

        $stream = $this->eventStore->load($patientId->toString(), 'PatientTherapeuticRecord');
        $events = iterator_to_array($stream);

        self::assertSame(
            $originalTimestamp->format('U.u'),
            $events[0]->occurredOn()->format('U.u'),
        );
    }
}
