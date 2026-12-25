<?php

declare(strict_types=1);

namespace App\AlertDecision\Application\Query\GetPatientAlerts;

use App\AlertDecision\Domain\Model\AlertStatus;
use App\SharedKernel\Application\Query\QueryHandler;
use App\UI\Http\ReadModel\AlertReadModel;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * Alertes a traiter d'un patient (PENDING, ACKNOWLEDGED), les plus recentes
 * d'abord, lues dans la projection `patient_alerts`.
 */
final readonly class GetPatientAlertsHandler implements QueryHandler
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @return list<AlertReadModel>
     */
    public function __invoke(GetPatientAlertsQuery $query): array
    {
        if (!Uuid::isValid($query->patientId)) {
            return [];
        }

        /** @var list<array{alert_id: string, patient_id: string, substance_a: string, substance_b: string, severity: string, clinical_risk: string, status: string}> $rows */
        $rows = $this->connection
            ->executeQuery(
                'SELECT alert_id, patient_id, substance_a, substance_b, severity, clinical_risk, status
                 FROM patient_alerts
                 WHERE patient_id = :patient_id
                   AND status IN (:statuses)
                 ORDER BY raised_at DESC',
                [
                    'patient_id' => $query->patientId,
                    'statuses' => [AlertStatus::PENDING->value, AlertStatus::ACKNOWLEDGED->value],
                ],
                ['statuses' => ArrayParameterType::STRING],
            )
            ->fetchAllAssociative();

        return array_map(
            static fn (array $row): AlertReadModel => new AlertReadModel(
                alertId: $row['alert_id'],
                patientId: $row['patient_id'],
                substanceA: $row['substance_a'],
                substanceB: $row['substance_b'],
                severity: $row['severity'],
                clinicalRisk: $row['clinical_risk'],
                status: $row['status'],
            ),
            $rows,
        );
    }
}
