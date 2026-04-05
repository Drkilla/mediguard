<?php

declare(strict_types=1);

namespace App\Tests\Integration\TherapeuticRecord\Application;

use App\SharedKernel\Domain\PatientId;
use App\TherapeuticRecord\Application\Command\AddTreatment\AddTreatmentCommand;
use App\TherapeuticRecord\Domain\Event\TherapeuticRecordCreated;
use App\TherapeuticRecord\Domain\Event\TreatmentAdded;
use App\TherapeuticRecord\Domain\Exception\DuplicateTreatmentException;
use App\TherapeuticRecord\Domain\Model\TreatmentId;
use App\TherapeuticRecord\Domain\Port\PatientTherapeuticRecordRepository;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class AddTreatmentHandlerTest extends KernelTestCase
{
    private MessageBusInterface $commandBus;
    private PatientTherapeuticRecordRepository $repository;
    private InMemoryTransport $asyncTransport;
    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $commandBus = $container->get('command.bus');
        $repository = $container->get(PatientTherapeuticRecordRepository::class);
        $transport = $container->get('messenger.transport.async');
        $connection = $container->get('doctrine.dbal.default_connection');

        \assert($commandBus instanceof MessageBusInterface);
        \assert($repository instanceof PatientTherapeuticRecordRepository);
        \assert($transport instanceof InMemoryTransport);
        \assert($connection instanceof Connection);

        $this->commandBus = $commandBus;
        $this->repository = $repository;
        $this->asyncTransport = $transport;
        $this->connection = $connection;

        $this->connection->executeStatement('TRUNCATE TABLE event_store RESTART IDENTITY');
        $this->asyncTransport->reset();
    }

    #[Test]
    public function it_auto_creates_record_and_adds_first_treatment(): void
    {
        $patientId = PatientId::generate();
        $treatmentId = TreatmentId::generate();

        $this->commandBus->dispatch(new AddTreatmentCommand(
            patientId: $patientId->toString(),
            treatmentId: $treatmentId->toString(),
            drugCisCode: '60001234',
            drugDenomination: 'COUMADINE 5 mg, comprime secable',
            activeSubstances: ['warfarine'],
            posologyDose: '5 mg',
            posologyFrequency: '1 fois par jour',
            posologyRoute: 'Orale',
        ));

        // 2 events dispatches : record auto-cree + traitement ajoute
        $sent = $this->asyncTransport->getSent();
        self::assertCount(2, $sent);
        self::assertInstanceOf(TherapeuticRecordCreated::class, $sent[0]->getMessage());
        self::assertInstanceOf(TreatmentAdded::class, $sent[1]->getMessage());

        // Etat persiste verifie via reload
        $reloaded = $this->repository->ofId($patientId);
        self::assertNotNull($reloaded);
        $treatments = $reloaded->activeTreatments();
        self::assertCount(1, $treatments);
        self::assertSame('COUMADINE 5 mg, comprime secable', $treatments[0]->drug()->denomination());
        self::assertSame('5 mg', $treatments[0]->posology()->dose());
    }

    #[Test]
    public function it_adds_a_second_treatment_to_an_existing_record(): void
    {
        $patientId = PatientId::generate();

        $this->commandBus->dispatch(new AddTreatmentCommand(
            patientId: $patientId->toString(),
            treatmentId: TreatmentId::generate()->toString(),
            drugCisCode: '60001234',
            drugDenomination: 'COUMADINE 5 mg, comprime secable',
            activeSubstances: ['warfarine'],
            posologyDose: '5 mg',
            posologyFrequency: '1 fois par jour',
            posologyRoute: 'Orale',
        ));
        $this->asyncTransport->reset();

        $this->commandBus->dispatch(new AddTreatmentCommand(
            patientId: $patientId->toString(),
            treatmentId: TreatmentId::generate()->toString(),
            drugCisCode: '60009012',
            drugDenomination: 'DOLIPRANE 500 mg, comprime',
            activeSubstances: ['paracetamol'],
            posologyDose: '1000 mg',
            posologyFrequency: 'Toutes les 6 heures si besoin',
            posologyRoute: 'Orale',
        ));

        // Pas de nouveau TherapeuticRecordCreated, juste TreatmentAdded
        $sent = $this->asyncTransport->getSent();
        self::assertCount(1, $sent);
        self::assertInstanceOf(TreatmentAdded::class, $sent[0]->getMessage());

        $reloaded = $this->repository->ofId($patientId);
        self::assertNotNull($reloaded);
        self::assertCount(2, $reloaded->activeTreatments());
    }

    #[Test]
    public function it_propagates_duplicate_treatment_exception(): void
    {
        $patientId = PatientId::generate();

        $this->commandBus->dispatch(new AddTreatmentCommand(
            patientId: $patientId->toString(),
            treatmentId: TreatmentId::generate()->toString(),
            drugCisCode: '60001234',
            drugDenomination: 'COUMADINE 5 mg, comprime secable',
            activeSubstances: ['warfarine'],
            posologyDose: '5 mg',
            posologyFrequency: '1 fois par jour',
            posologyRoute: 'Orale',
        ));

        $this->expectException(HandlerFailedException::class);

        try {
            $this->commandBus->dispatch(new AddTreatmentCommand(
                patientId: $patientId->toString(),
                treatmentId: TreatmentId::generate()->toString(),
                drugCisCode: '60001234', // meme CIS — doublon
                drugDenomination: 'COUMADINE 5 mg, comprime secable',
                activeSubstances: ['warfarine'],
                posologyDose: '10 mg',
                posologyFrequency: '1 fois par jour',
                posologyRoute: 'Orale',
            ));
        } catch (HandlerFailedException $e) {
            $previous = $e->getPrevious();
            self::assertInstanceOf(DuplicateTreatmentException::class, $previous);
            throw $e;
        }
    }

    #[Test]
    public function it_rejects_invalid_cis_code(): void
    {
        $this->expectException(HandlerFailedException::class);

        try {
            $this->commandBus->dispatch(new AddTreatmentCommand(
                patientId: PatientId::generate()->toString(),
                treatmentId: TreatmentId::generate()->toString(),
                drugCisCode: '12345', // pas 8 chiffres
                drugDenomination: 'FOO',
                activeSubstances: ['substance'],
                posologyDose: '1 mg',
                posologyFrequency: '1x/j',
                posologyRoute: 'Orale',
            ));
        } catch (HandlerFailedException $e) {
            $previous = $e->getPrevious();
            self::assertInstanceOf(\InvalidArgumentException::class, $previous);
            throw $e;
        }
    }
}
