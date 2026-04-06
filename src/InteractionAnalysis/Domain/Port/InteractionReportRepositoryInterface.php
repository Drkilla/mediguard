<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Domain\Port;

use App\InteractionAnalysis\Domain\Model\PatientInteractionReport;
use App\SharedKernel\Domain\PatientId;

/**
 * Port de persistence de l'Aggregate PatientInteractionReport.
 *
 * Contrat abstrait : l'implementation concrete delegue a l'Event Store.
 */
interface InteractionReportRepositoryInterface
{
    /**
     * Persiste les evenements non commites de l'agregat.
     *
     * @throws \App\SharedKernel\EventSourcing\ConcurrencyException si l'agregat a ete modifie entre-temps
     */
    public function save(PatientInteractionReport $report): void;

    /**
     * Reconstitue l'agregat depuis son flux d'evenements.
     *
     * Retourne null si aucun rapport n'existe pour ce patient.
     */
    public function ofPatientId(PatientId $patientId): ?PatientInteractionReport;
}
