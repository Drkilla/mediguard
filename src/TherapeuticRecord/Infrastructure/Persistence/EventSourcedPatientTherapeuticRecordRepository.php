<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Infrastructure\Persistence;

use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\EventStore;
use App\SharedKernel\EventSourcing\EventStream;
use App\TherapeuticRecord\Domain\Model\PatientTherapeuticRecord;
use App\TherapeuticRecord\Domain\Port\PatientTherapeuticRecordRepository;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Repository Event Sourced de l'Aggregate PatientTherapeuticRecord.
 *
 * Persiste les uncommitted events via l'EventStore, puis les dispatche
 * sur l'event.bus (async) conformement a l'ADR 0001 (Option A).
 * Reconstitue l'agregat par replay du flux complet.
 */
final class EventSourcedPatientTherapeuticRecordRepository implements PatientTherapeuticRecordRepository
{
    private const AGGREGATE_TYPE = 'PatientTherapeuticRecord';

    public function __construct(
        private readonly EventStore $eventStore,
        #[Target('eventBus')]
        private readonly MessageBusInterface $eventBus,
    ) {
    }

    public function save(PatientTherapeuticRecord $record): void
    {
        $uncommitted = $record->uncommittedEvents();

        if ([] === $uncommitted) {
            return;
        }

        $this->eventStore->append(
            $record->aggregateId(),
            self::AGGREGATE_TYPE,
            new EventStream($uncommitted),
            $record->aggregateVersion(),
        );

        $record->flushEvents();

        // ADR 0001 : dispatch apres append reussi. Fail-fast si bus KO.
        foreach ($uncommitted as $event) {
            $this->eventBus->dispatch($event);
        }
    }

    public function ofId(PatientId $patientId): ?PatientTherapeuticRecord
    {
        $stream = $this->eventStore->load($patientId->toString(), self::AGGREGATE_TYPE);

        if (0 === \count($stream)) {
            return null;
        }

        return PatientTherapeuticRecord::reconstituteFrom($stream);
    }
}
