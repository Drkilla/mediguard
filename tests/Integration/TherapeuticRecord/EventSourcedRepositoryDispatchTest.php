<?php

declare(strict_types=1);

namespace App\Tests\Integration\TherapeuticRecord;

use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\DomainEvent;
use App\TherapeuticRecord\Domain\Event\TherapeuticRecordCreated;
use App\TherapeuticRecord\Domain\Event\TreatmentAdded;
use App\TherapeuticRecord\Domain\Model\PatientTherapeuticRecord;
use App\TherapeuticRecord\Domain\Model\TreatmentId;
use App\TherapeuticRecord\Domain\Port\PatientTherapeuticRecordRepository;
use App\Tests\Mother\DrugReferenceMother;
use App\Tests\Mother\PosologyMother;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * Verifie le contrat ADR 0001 (Option A) :
 * le repository dispatche les DomainEvents sur event.bus juste apres append().
 */
final class EventSourcedRepositoryDispatchTest extends KernelTestCase
{
    private PatientTherapeuticRecordRepository $repository;
    private InMemoryTransport $asyncTransport;
    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $repository = $container->get(PatientTherapeuticRecordRepository::class);
        $transport = $container->get('messenger.transport.async');
        $connection = $container->get('doctrine.dbal.default_connection');

        \assert($repository instanceof PatientTherapeuticRecordRepository);
        \assert($transport instanceof InMemoryTransport);
        \assert($connection instanceof Connection);

        $this->repository = $repository;
        $this->asyncTransport = $transport;
        $this->connection = $connection;

        $this->connection->executeStatement('TRUNCATE TABLE event_store RESTART IDENTITY');
        $this->asyncTransport->reset();
    }

    #[Test]
    public function it_dispatches_each_uncommitted_event_to_the_async_transport(): void
    {
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecord::create($patientId);
        $record->addTreatment(
            TreatmentId::generate(),
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(),
        );

        $this->repository->save($record);

        $sent = $this->asyncTransport->getSent();
        self::assertCount(2, $sent);

        $messages = array_map(static fn ($envelope) => $envelope->getMessage(), $sent);
        self::assertInstanceOf(TherapeuticRecordCreated::class, $messages[0]);
        self::assertInstanceOf(TreatmentAdded::class, $messages[1]);
    }

    #[Test]
    public function each_dispatched_message_is_a_domain_event(): void
    {
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecord::create($patientId);
        $record->addTreatment(
            TreatmentId::generate(),
            DrugReferenceMother::paracetamol(),
            PosologyMother::paracetamol(),
        );

        $this->repository->save($record);

        foreach ($this->asyncTransport->getSent() as $envelope) {
            self::assertInstanceOf(DomainEvent::class, $envelope->getMessage());
        }
    }

    #[Test]
    public function it_does_not_dispatch_when_no_uncommitted_events(): void
    {
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecord::create($patientId);
        $this->repository->save($record);
        $this->asyncTransport->reset();

        // Second save sans nouvelles mutations : uncommittedEvents vide
        $this->repository->save($record);

        self::assertCount(0, $this->asyncTransport->getSent());
    }

    #[Test]
    public function it_dispatches_only_new_events_after_reload_and_mutation(): void
    {
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecord::create($patientId);
        $this->repository->save($record);
        $this->asyncTransport->reset();

        $reloaded = $this->repository->ofId($patientId);
        self::assertNotNull($reloaded);
        $reloaded->addTreatment(
            TreatmentId::generate(),
            DrugReferenceMother::fluconazole(),
            PosologyMother::fluconazole(),
        );

        $this->repository->save($reloaded);

        $sent = $this->asyncTransport->getSent();
        self::assertCount(1, $sent);
        self::assertInstanceOf(TreatmentAdded::class, $sent[0]->getMessage());
    }
}
