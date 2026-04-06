<?php

declare(strict_types=1);

namespace App\AlertDecision\Infrastructure\Persistence;

use App\AlertDecision\Domain\Model\AlertId;
use App\AlertDecision\Domain\Model\ClinicalAlert;
use App\AlertDecision\Domain\Port\AlertRepositoryInterface;
use App\SharedKernel\EventSourcing\EventStore;
use App\SharedKernel\EventSourcing\EventStream;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\MessageBusInterface;

final class EventSourcedAlertRepository implements AlertRepositoryInterface
{
    private const AGGREGATE_TYPE = 'ClinicalAlert';

    public function __construct(
        private readonly EventStore $eventStore,
        #[Target('eventBus')]
        private readonly MessageBusInterface $eventBus,
    ) {
    }

    public function save(ClinicalAlert $alert): void
    {
        $uncommitted = $alert->uncommittedEvents();

        if ([] === $uncommitted) {
            return;
        }

        $this->eventStore->append(
            $alert->aggregateId(),
            self::AGGREGATE_TYPE,
            new EventStream($uncommitted),
            $alert->aggregateVersion(),
        );

        $alert->flushEvents();

        foreach ($uncommitted as $event) {
            $this->eventBus->dispatch($event);
        }
    }

    public function ofId(AlertId $alertId): ?ClinicalAlert
    {
        $stream = $this->eventStore->load($alertId->toString(), self::AGGREGATE_TYPE);

        if (0 === \count($stream)) {
            return null;
        }

        return ClinicalAlert::reconstituteFrom($stream);
    }
}
