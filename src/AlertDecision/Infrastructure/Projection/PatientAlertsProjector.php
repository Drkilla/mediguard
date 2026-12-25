<?php

declare(strict_types=1);

namespace App\AlertDecision\Infrastructure\Projection;

use App\AlertDecision\Domain\Event\AlertAcknowledged;
use App\AlertDecision\Domain\Event\AlertOverridden;
use App\AlertDecision\Domain\Event\AlertRaised;
use App\AlertDecision\Domain\Event\AlertResolved;
use App\AlertDecision\Domain\Model\AlertId;
use App\AlertDecision\Domain\Model\AlertStatus;
use App\SharedKernel\EventSourcing\DomainEvent;
use Doctrine\DBAL\Connection;

/**
 * Projection read-side des alertes cliniques, une ligne par alerte.
 *
 * Appelee par EventSourcedAlertRepository dans la transaction qui ecrit les
 * events (ADR 0003) : une alerte enregistree est toujours visible.
 */
final readonly class PatientAlertsProjector
{
    public const TABLE = 'patient_alerts';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function project(DomainEvent $event): void
    {
        match (true) {
            $event instanceof AlertRaised => $this->insert($event),
            $event instanceof AlertAcknowledged => $this->changeStatus($event->alertId(), AlertStatus::ACKNOWLEDGED),
            $event instanceof AlertOverridden => $this->changeStatus($event->alertId(), AlertStatus::OVERRIDDEN),
            $event instanceof AlertResolved => $this->changeStatus($event->alertId(), AlertStatus::RESOLVED),
            default => null,
        };
    }

    private function insert(AlertRaised $event): void
    {
        $this->connection->insert(self::TABLE, [
            'alert_id' => $event->alertId()->toString(),
            'patient_id' => $event->patientId()->toString(),
            'substance_a' => $event->substanceA(),
            'substance_b' => $event->substanceB(),
            'severity' => $event->severity()->value,
            'clinical_risk' => $event->clinicalRisk(),
            'status' => AlertStatus::PENDING->value,
            'raised_at' => $event->occurredOn()->format('Y-m-d H:i:s.uP'),
        ]);
    }

    private function changeStatus(AlertId $alertId, AlertStatus $status): void
    {
        $this->connection->update(
            self::TABLE,
            ['status' => $status->value],
            ['alert_id' => $alertId->toString()],
        );
    }
}
