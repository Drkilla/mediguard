<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Infrastructure\Persistence;

use App\InteractionAnalysis\Domain\Model\PatientInteractionReport;
use App\InteractionAnalysis\Domain\Port\InteractionReportRepositoryInterface;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\EventStore;
use App\SharedKernel\EventSourcing\EventStream;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Repository Event Sourced de l'Aggregate PatientInteractionReport.
 *
 * Persiste les uncommitted events via l'EventStore, puis les dispatche
 * sur l'event.bus (async) conformement a l'ADR 0001 (Option A).
 */
final class EventSourcedInteractionReportRepository implements InteractionReportRepositoryInterface
{
    private const AGGREGATE_TYPE = 'PatientInteractionReport';

    public function __construct(
        private readonly EventStore $eventStore,
        #[Target('eventBus')]
        private readonly MessageBusInterface $eventBus,
    ) {
    }

    public function save(PatientInteractionReport $report): void
    {
        $uncommitted = $report->uncommittedEvents();

        if ([] === $uncommitted) {
            return;
        }

        $this->eventStore->append(
            $report->aggregateId(),
            self::AGGREGATE_TYPE,
            new EventStream($uncommitted),
            $report->aggregateVersion(),
        );

        $report->flushEvents();

        foreach ($uncommitted as $event) {
            $this->eventBus->dispatch($event);
        }
    }

    public function ofPatientId(PatientId $patientId): ?PatientInteractionReport
    {
        $stream = $this->eventStore->load($patientId->toString(), self::AGGREGATE_TYPE);

        if (0 === \count($stream)) {
            return null;
        }

        return PatientInteractionReport::reconstituteFrom($stream);
    }
}
