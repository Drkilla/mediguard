<?php

declare(strict_types=1);

namespace App\Tests\Integration\InteractionAnalysis;

use App\DrugCatalog\Domain\Model\Severity;
use App\InteractionAnalysis\Domain\Event\CriticalInteractionDetected;
use App\InteractionAnalysis\Domain\Event\InteractionAnalysisCompleted;
use App\InteractionAnalysis\Domain\Model\DetectedInteraction;
use App\InteractionAnalysis\Domain\Model\InteractionReport;
use App\InteractionAnalysis\Domain\Model\MatchType;
use App\InteractionAnalysis\Domain\Model\PatientInteractionReport;
use App\InteractionAnalysis\Domain\Port\InteractionReportRepositoryInterface;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\DomainEvent;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * Tests d'integration pour le repository Event Sourced de PatientInteractionReport.
 *
 * Verifie le round-trip save/reload et le dispatch des events sur le bus async.
 */
final class EventSourcedInteractionReportRepositoryTest extends KernelTestCase
{
    private InteractionReportRepositoryInterface $repository;
    private InMemoryTransport $asyncTransport;
    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $repository = $container->get(InteractionReportRepositoryInterface::class);
        $transport = $container->get('messenger.transport.async');
        $connection = $container->get('doctrine.dbal.default_connection');

        \assert($repository instanceof InteractionReportRepositoryInterface);
        \assert($transport instanceof InMemoryTransport);
        \assert($connection instanceof Connection);

        $this->repository = $repository;
        $this->asyncTransport = $transport;
        $this->connection = $connection;

        $this->connection->executeStatement('TRUNCATE TABLE event_store RESTART IDENTITY');
        $this->asyncTransport->reset();
    }

    // -----------------------------------------------------------------------
    // Round-trip save + reload
    // -----------------------------------------------------------------------

    #[Test]
    public function it_saves_and_reconstitutes_a_report_with_interactions(): void
    {
        $patientId = PatientId::generate();
        $report = $this->reportWithWarfarineFluconazole($patientId);

        $aggregate = PatientInteractionReport::analyze($patientId, $report);
        $this->repository->save($aggregate);

        $reloaded = $this->repository->ofPatientId($patientId);

        self::assertNotNull($reloaded);
        self::assertSame($patientId->toString(), $reloaded->aggregateId());
        self::assertCount(1, $reloaded->detectedInteractions());
        self::assertSame('warfarine', $reloaded->detectedInteractions()[0]->substanceA);
    }

    #[Test]
    public function it_saves_and_reconstitutes_an_empty_report(): void
    {
        $patientId = PatientId::generate();
        $report = new InteractionReport($patientId, new \DateTimeImmutable(), []);

        $aggregate = PatientInteractionReport::analyze($patientId, $report);
        $this->repository->save($aggregate);

        $reloaded = $this->repository->ofPatientId($patientId);

        self::assertNotNull($reloaded);
        self::assertCount(0, $reloaded->detectedInteractions());
    }

    #[Test]
    public function it_returns_null_for_unknown_patient(): void
    {
        $result = $this->repository->ofPatientId(PatientId::generate());

        self::assertNull($result);
    }

    #[Test]
    public function it_persists_update_and_preserves_state(): void
    {
        $patientId = PatientId::generate();

        // Premiere analyse : vide
        $firstReport = new InteractionReport($patientId, new \DateTimeImmutable(), []);
        $aggregate = PatientInteractionReport::analyze($patientId, $firstReport);
        $this->repository->save($aggregate);

        // Reload + update avec interactions
        $reloaded = $this->repository->ofPatientId($patientId);
        self::assertNotNull($reloaded);

        $secondReport = $this->reportWithWarfarineFluconazole($patientId);
        $reloaded->update($secondReport);
        $this->repository->save($reloaded);

        // Re-reload et verifie l'etat
        $final = $this->repository->ofPatientId($patientId);
        self::assertNotNull($final);
        self::assertCount(1, $final->detectedInteractions());
    }

    // -----------------------------------------------------------------------
    // Dispatch sur event.bus
    // -----------------------------------------------------------------------

    #[Test]
    public function it_dispatches_events_to_async_transport_after_save(): void
    {
        $patientId = PatientId::generate();
        $report = $this->reportWithWarfarineFluconazole($patientId);

        $aggregate = PatientInteractionReport::analyze($patientId, $report);
        $this->repository->save($aggregate);

        $sent = $this->asyncTransport->getSent();
        // InteractionAnalysisCompleted + CriticalInteractionDetected
        self::assertCount(2, $sent);

        $messages = array_map(static fn ($envelope) => $envelope->getMessage(), $sent);
        self::assertInstanceOf(InteractionAnalysisCompleted::class, $messages[0]);
        self::assertInstanceOf(CriticalInteractionDetected::class, $messages[1]);

        foreach ($sent as $envelope) {
            self::assertInstanceOf(DomainEvent::class, $envelope->getMessage());
        }
    }

    #[Test]
    public function it_does_not_dispatch_when_saving_without_uncommitted_events(): void
    {
        $patientId = PatientId::generate();
        $report = new InteractionReport($patientId, new \DateTimeImmutable(), []);
        $aggregate = PatientInteractionReport::analyze($patientId, $report);
        $this->repository->save($aggregate);
        $this->asyncTransport->reset();

        // Second save : pas d'uncommitted events
        $this->repository->save($aggregate);

        self::assertCount(0, $this->asyncTransport->getSent());
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function reportWithWarfarineFluconazole(PatientId $patientId): InteractionReport
    {
        $interaction = new DetectedInteraction(
            'warfarine',
            'fluconazole',
            Severity::CI,
            'Hemorragie potentiellement fatale',
            'Inhibition CYP2C9',
            'Association contre-indiquee',
            MatchType::DIRECT,
        );

        return new InteractionReport($patientId, new \DateTimeImmutable(), [$interaction]);
    }
}
