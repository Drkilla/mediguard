<?php

declare(strict_types=1);

namespace App\Tests\Integration\TherapeuticRecord;

use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\Domain\UserId;
use App\TherapeuticRecord\Domain\Exception\DuplicateTreatmentException;
use App\TherapeuticRecord\Domain\Model\ModificationReason;
use App\TherapeuticRecord\Domain\Model\PatientTherapeuticRecord;
use App\TherapeuticRecord\Domain\Model\StopReason;
use App\TherapeuticRecord\Domain\Model\TreatmentId;
use App\TherapeuticRecord\Domain\Port\PatientTherapeuticRecordRepository;
use App\Tests\Mother\DrugReferenceMother;
use App\Tests\Mother\PosologyMother;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class EventSourcedRepositoryTest extends KernelTestCase
{
    private PatientTherapeuticRecordRepository $repository;
    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $repository = $container->get(PatientTherapeuticRecordRepository::class);
        $connection = $container->get('doctrine.dbal.default_connection');

        \assert($repository instanceof PatientTherapeuticRecordRepository);
        \assert($connection instanceof Connection);

        $this->repository = $repository;
        $this->connection = $connection;

        $this->connection->executeStatement('TRUNCATE TABLE event_store RESTART IDENTITY');
    }

    #[Test]
    public function it_saves_and_reconstitutes_an_empty_record(): void
    {
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecord::create($patientId);

        $this->repository->save($record);

        $reloaded = $this->repository->ofId($patientId);

        self::assertNotNull($reloaded);
        self::assertSame($patientId->toString(), $reloaded->aggregateId());
        self::assertSame([], $reloaded->activeTreatments());
    }

    #[Test]
    public function it_reconstitutes_record_with_active_treatments(): void
    {
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecord::create($patientId);
        $record->addTreatment(
            TreatmentId::generate(),
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(),
        );
        $record->addTreatment(
            TreatmentId::generate(),
            DrugReferenceMother::paracetamol(),
            PosologyMother::paracetamol(),
        );

        $this->repository->save($record);

        $reloaded = $this->repository->ofId($patientId);

        self::assertNotNull($reloaded);
        self::assertCount(2, $reloaded->activeTreatments());
    }

    #[Test]
    public function it_preserves_invariants_after_reload(): void
    {
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecord::create($patientId);
        $record->addTreatment(
            TreatmentId::generate(),
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(),
        );

        $this->repository->save($record);
        $reloaded = $this->repository->ofId($patientId);
        self::assertNotNull($reloaded);

        // L'invariant "pas de doublon CISCode" doit tenir apres reload
        $this->expectException(DuplicateTreatmentException::class);
        $reloaded->addTreatment(
            TreatmentId::generate(),
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(),
        );
    }

    #[Test]
    public function it_returns_null_for_unknown_patient(): void
    {
        $unknownPatient = PatientId::generate();

        $result = $this->repository->ofId($unknownPatient);

        self::assertNull($result);
    }

    #[Test]
    public function it_is_idempotent_when_saving_same_record_twice(): void
    {
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecord::create($patientId);
        $record->addTreatment(
            TreatmentId::generate(),
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(),
        );

        $this->repository->save($record);
        // Second save : uncommittedEvents est vide apres flushEvents, donc pas de doublon
        $this->repository->save($record);

        $count = (int) $this->connection
            ->executeQuery(
                'SELECT COUNT(*) FROM event_store WHERE aggregate_id = :id',
                ['id' => $patientId->toString()],
            )
            ->fetchOne();

        self::assertSame(2, $count); // TherapeuticRecordCreated + TreatmentAdded
    }

    #[Test]
    public function it_persists_full_lifecycle_stop_and_modify(): void
    {
        $patientId = PatientId::generate();
        $treatmentId = TreatmentId::generate();
        $userId = UserId::generate();

        $record = PatientTherapeuticRecord::create($patientId);
        $record->addTreatment(
            $treatmentId,
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(),
        );
        $record->modifyPosology(
            $treatmentId,
            PosologyMother::warfarineAugmentee(),
            ModificationReason::fromString('INR trop bas, ajustement necessaire'),
            $userId,
        );
        $this->repository->save($record);

        // Charge et arrete le traitement
        $reloaded = $this->repository->ofId($patientId);
        self::assertNotNull($reloaded);
        $reloaded->stopTreatment(
            $treatmentId,
            StopReason::fromString('Fin de traitement prescrite'),
            $userId,
        );
        $this->repository->save($reloaded);

        // Recharge et verifie l'etat final
        $final = $this->repository->ofId($patientId);
        self::assertNotNull($final);
        self::assertCount(0, $final->activeTreatments());
    }
}
