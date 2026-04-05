<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Infrastructure\Persistence;

use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\EventStore;
use App\SharedKernel\EventSourcing\EventStream;
use App\TherapeuticRecord\Domain\Model\PatientTherapeuticRecord;
use App\TherapeuticRecord\Domain\Port\PatientTherapeuticRecordRepository;

/**
 * Repository Event Sourced de l'Aggregate PatientTherapeuticRecord.
 *
 * Persiste les uncommitted events via l'EventStore et reconstitue
 * l'agregat par replay du flux complet.
 */
final class EventSourcedPatientTherapeuticRecordRepository implements PatientTherapeuticRecordRepository
{
    private const AGGREGATE_TYPE = 'PatientTherapeuticRecord';

    public function __construct(
        private readonly EventStore $eventStore,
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
    }

    public function ofId(PatientId $patientId): ?PatientTherapeuticRecord
    {
        $stream = $this->eventStore->load($patientId->toString());

        if (0 === \count($stream)) {
            return null;
        }

        return PatientTherapeuticRecord::reconstituteFrom($stream);
    }
}
