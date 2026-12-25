<?php

declare(strict_types=1);

namespace App\Tests\Integration\AlertDecision;

use App\AlertDecision\Domain\Event\AlertAcknowledged;
use App\AlertDecision\Domain\Event\AlertRaised;
use App\AlertDecision\Domain\Model\AlertId;
use App\AlertDecision\Domain\Model\AlertStatus;
use App\AlertDecision\Domain\Model\ClinicalAlert;
use App\AlertDecision\Domain\Model\Justification;
use App\AlertDecision\Domain\Port\AlertRepositoryInterface;
use App\DrugCatalog\Domain\Model\Severity;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\Domain\UserId;
use App\SharedKernel\EventSourcing\DomainEvent;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * Tests d'integration pour le repository Event Sourced de ClinicalAlert.
 *
 * Verifie le round-trip save/reload et le dispatch des events sur le bus async.
 */
final class EventSourcedAlertRepositoryTest extends KernelTestCase
{
    private AlertRepositoryInterface $repository;
    private InMemoryTransport $asyncTransport;
    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $repository = $container->get(AlertRepositoryInterface::class);
        $transport = $container->get('messenger.transport.async');
        $connection = $container->get('doctrine.dbal.default_connection');

        \assert($repository instanceof AlertRepositoryInterface);
        \assert($transport instanceof InMemoryTransport);
        \assert($connection instanceof Connection);

        $this->repository = $repository;
        $this->asyncTransport = $transport;
        $this->connection = $connection;

        $this->connection->executeStatement('TRUNCATE TABLE event_store, patient_alerts RESTART IDENTITY');
        $this->asyncTransport->reset();
    }

    // -----------------------------------------------------------------------
    // Round-trip save + reload
    // -----------------------------------------------------------------------

    #[Test]
    public function it_saves_and_reconstitutes_an_alert(): void
    {
        $alertId = AlertId::generate();
        $patientId = PatientId::generate();

        $alert = ClinicalAlert::raise(
            $alertId,
            $patientId,
            'warfarine',
            'fluconazole',
            Severity::CI,
            'Hemorragie potentiellement fatale par inhibition du CYP2C9',
        );

        $this->repository->save($alert);

        $reloaded = $this->repository->ofId($alertId);

        self::assertNotNull($reloaded);
        self::assertSame($alertId->toString(), $reloaded->aggregateId());
        self::assertSame($patientId->toString(), $reloaded->patientId()->toString());
        self::assertSame(AlertStatus::PENDING, $reloaded->status());
    }

    #[Test]
    public function it_returns_null_for_unknown_alert(): void
    {
        $result = $this->repository->ofId(AlertId::generate());

        self::assertNull($result);
    }

    #[Test]
    public function it_persists_full_lifecycle_and_preserves_state(): void
    {
        $alertId = AlertId::generate();
        $userId = UserId::generate();
        $justification = Justification::fromString(
            'Le rapport benefice/risque a ete evalue par le pharmacien clinicien et le prescripteur. Surveillance INR bi-hebdomadaire.',
        );

        // raise → save → reload
        $alert = $this->raiseAlert($alertId);
        $this->repository->save($alert);

        $reloaded = $this->repository->ofId($alertId);
        self::assertNotNull($reloaded);
        self::assertSame(AlertStatus::PENDING, $reloaded->status());

        // acknowledge → save → reload
        $reloaded->acknowledge($userId);
        $this->repository->save($reloaded);

        $reloaded = $this->repository->ofId($alertId);
        self::assertNotNull($reloaded);
        self::assertSame(AlertStatus::ACKNOWLEDGED, $reloaded->status());

        // override → save → reload
        $reloaded->override($userId, $justification);
        $this->repository->save($reloaded);

        $reloaded = $this->repository->ofId($alertId);
        self::assertNotNull($reloaded);
        self::assertSame(AlertStatus::OVERRIDDEN, $reloaded->status());

        // resolve → save → reload
        $reloaded->resolve($userId);
        $this->repository->save($reloaded);

        $reloaded = $this->repository->ofId($alertId);
        self::assertNotNull($reloaded);
        self::assertSame(AlertStatus::RESOLVED, $reloaded->status());
    }

    // -----------------------------------------------------------------------
    // Dispatch sur event bus
    // -----------------------------------------------------------------------

    #[Test]
    public function it_dispatches_events_to_async_transport_after_save(): void
    {
        $alert = $this->raiseAlert();
        $this->repository->save($alert);

        $sent = $this->asyncTransport->getSent();
        self::assertCount(1, $sent);

        $message = $sent[0]->getMessage();
        self::assertInstanceOf(AlertRaised::class, $message);
        self::assertInstanceOf(DomainEvent::class, $message);
    }

    #[Test]
    public function it_dispatches_multiple_events_across_saves(): void
    {
        $alertId = AlertId::generate();
        $userId = UserId::generate();

        // Premier save : raise → 1 event
        $alert = $this->raiseAlert($alertId);
        $this->repository->save($alert);

        $sent = $this->asyncTransport->getSent();
        self::assertCount(1, $sent);
        self::assertInstanceOf(AlertRaised::class, $sent[0]->getMessage());

        $this->asyncTransport->reset();

        // Second save : acknowledge → 1 event
        $reloaded = $this->repository->ofId($alertId);
        self::assertNotNull($reloaded);
        $reloaded->acknowledge($userId);
        $this->repository->save($reloaded);

        $sent = $this->asyncTransport->getSent();
        self::assertCount(1, $sent);
        self::assertInstanceOf(AlertAcknowledged::class, $sent[0]->getMessage());
    }

    #[Test]
    public function it_does_not_dispatch_when_saving_without_uncommitted_events(): void
    {
        $alert = $this->raiseAlert();
        $this->repository->save($alert);
        $this->asyncTransport->reset();

        // Second save : pas de nouveaux events
        $this->repository->save($alert);

        self::assertCount(0, $this->asyncTransport->getSent());
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function raiseAlert(?AlertId $alertId = null): ClinicalAlert
    {
        return ClinicalAlert::raise(
            $alertId ?? AlertId::generate(),
            PatientId::generate(),
            'warfarine',
            'fluconazole',
            Severity::CI,
            'Hemorragie potentiellement fatale par inhibition du CYP2C9',
        );
    }
}
