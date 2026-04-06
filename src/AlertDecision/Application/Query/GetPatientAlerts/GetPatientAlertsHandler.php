<?php

declare(strict_types=1);

namespace App\AlertDecision\Application\Query\GetPatientAlerts;

use App\AlertDecision\Domain\Model\AlertStatus;
use App\AlertDecision\Domain\Model\ClinicalAlert;
use App\SharedKernel\Application\Query\QueryHandler;
use App\SharedKernel\EventSourcing\EventStore;
use App\UI\Http\ReadModel\AlertReadModel;
use Doctrine\DBAL\Connection;

// TODO: projection denormalisee — remplacer ce scan de l'EventStore par une
// table read-side `patient_alerts` alimentee par les events AlertRaised,
// AlertAcknowledged, AlertOverridden, AlertResolved. Ce handler reconstitue
// chaque alerte individuellement, ce qui ne scale pas au-dela du MVP.

final readonly class GetPatientAlertsHandler implements QueryHandler
{
    public function __construct(
        private Connection $connection,
        private EventStore $eventStore,
    ) {
    }

    /**
     * @return list<AlertReadModel>
     */
    public function __invoke(GetPatientAlertsQuery $query): array
    {
        $alertIds = $this->findAlertIdsForPatient($query->patientId);

        $result = [];

        foreach ($alertIds as $row) {
            $stream = $this->eventStore->load($row['alertId'], 'ClinicalAlert');

            if (0 === \count($stream)) {
                continue;
            }

            $alert = ClinicalAlert::reconstituteFrom($stream);

            if (!\in_array($alert->status(), [AlertStatus::PENDING, AlertStatus::ACKNOWLEDGED], true)) {
                continue;
            }

            $result[] = new AlertReadModel(
                alertId: $row['alertId'],
                patientId: $query->patientId,
                substanceA: $row['substanceA'],
                substanceB: $row['substanceB'],
                severity: $row['severity'],
                clinicalRisk: $row['clinicalRisk'],
                status: $alert->status()->value,
            );
        }

        return $result;
    }

    /**
     * @return list<array{alertId: string, substanceA: string, substanceB: string, severity: string, clinicalRisk: string}>
     */
    private function findAlertIdsForPatient(string $patientId): array
    {
        /** @var list<array{event_payload: string}> $rows */
        $rows = $this->connection
            ->executeQuery(
                "SELECT event_payload FROM event_store
                 WHERE aggregate_type = 'ClinicalAlert'
                   AND event_name = 'alert_raised'
                 ORDER BY occurred_on DESC",
            )
            ->fetchAllAssociative();

        $alerts = [];

        foreach ($rows as $row) {
            /** @var array{patient_id: string, alert_id: string, substance_a: string, substance_b: string, severity: string, clinical_risk: string} $payload */
            $payload = json_decode($row['event_payload'], true, 512, JSON_THROW_ON_ERROR);

            if ($payload['patient_id'] !== $patientId) {
                continue;
            }

            $alerts[] = [
                'alertId' => $payload['alert_id'],
                'substanceA' => $payload['substance_a'],
                'substanceB' => $payload['substance_b'],
                'severity' => $payload['severity'],
                'clinicalRisk' => $payload['clinical_risk'],
            ];
        }

        return $alerts;
    }
}
