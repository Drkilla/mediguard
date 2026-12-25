<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Projection read-side `patient_alerts`, remplie a partir des events deja enregistres.
 */
final class Version20261225160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create patient_alerts projection and backfill it from event_store';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE patient_alerts (
                alert_id UUID NOT NULL,
                patient_id UUID NOT NULL,
                substance_a VARCHAR(255) NOT NULL,
                substance_b VARCHAR(255) NOT NULL,
                severity VARCHAR(10) NOT NULL,
                clinical_risk TEXT NOT NULL,
                status VARCHAR(20) NOT NULL,
                raised_at TIMESTAMP(6) WITH TIME ZONE NOT NULL,
                PRIMARY KEY (alert_id)
            )
        SQL);

        $this->addSql(<<<'SQL'
            CREATE INDEX idx_patient_alerts_patient_status
                ON patient_alerts (patient_id, status, raised_at DESC)
        SQL);

        $this->addSql(<<<'SQL'
            INSERT INTO patient_alerts
                (alert_id, patient_id, substance_a, substance_b, severity, clinical_risk, status, raised_at)
            SELECT
                raised.aggregate_id,
                (raised.event_payload->>'patient_id')::uuid,
                raised.event_payload->>'substance_a',
                raised.event_payload->>'substance_b',
                raised.event_payload->>'severity',
                raised.event_payload->>'clinical_risk',
                CASE latest.event_name
                    WHEN 'alert_acknowledged' THEN 'ACKNOWLEDGED'
                    WHEN 'alert_overridden' THEN 'OVERRIDDEN'
                    WHEN 'alert_resolved' THEN 'RESOLVED'
                    ELSE 'PENDING'
                END,
                raised.occurred_on
            FROM event_store raised
            JOIN LATERAL (
                SELECT event_name
                FROM event_store
                WHERE aggregate_id = raised.aggregate_id
                ORDER BY event_version DESC
                LIMIT 1
            ) latest ON TRUE
            WHERE raised.aggregate_type = 'ClinicalAlert'
              AND raised.event_name = 'alert_raised'
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE patient_alerts');
    }
}
