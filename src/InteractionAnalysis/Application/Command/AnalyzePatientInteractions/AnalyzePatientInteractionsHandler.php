<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Application\Command\AnalyzePatientInteractions;

use App\DrugCatalog\Domain\Port\DrugRepositoryInterface;
use App\InteractionAnalysis\Domain\Model\ActiveTreatments;
use App\InteractionAnalysis\Domain\Model\PatientInteractionReport;
use App\InteractionAnalysis\Domain\Port\InteractionReportRepositoryInterface;
use App\InteractionAnalysis\Domain\Service\InteractionEngine;
use App\SharedKernel\Application\Command\CommandHandler;
use App\SharedKernel\Domain\ActiveSubstance;
use App\SharedKernel\Domain\PatientId;
use App\TherapeuticRecord\Domain\Port\PatientTherapeuticRecordRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Orchestre l'analyse d'interactions medicamenteuses pour un patient.
 *
 * 1. Charge le bilan therapeutique (traitements actifs)
 * 2. Enrichit chaque traitement avec les substances DCI normalisees du Drug Catalog
 * 3. Delegue l'analyse au moteur d'interactions (InteractionEngine)
 * 4. Persiste le rapport (creation ou mise a jour)
 */
#[AsMessageHandler(bus: 'command.bus')]
final readonly class AnalyzePatientInteractionsHandler implements CommandHandler
{
    public function __construct(
        private PatientTherapeuticRecordRepository $therapeuticRecordRepository,
        private DrugRepositoryInterface $drugRepository,
        private InteractionEngine $interactionEngine,
        private InteractionReportRepositoryInterface $interactionReportRepository,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(AnalyzePatientInteractionsCommand $command): void
    {
        $patientId = PatientId::fromString($command->patientId);

        $record = $this->therapeuticRecordRepository->ofId($patientId);

        if (null === $record) {
            return; // Pas de bilan therapeutique = rien a analyser
        }

        $activeTreatmentsList = $record->activeTreatments();

        // Enrichissement : associer chaque traitement a ses substances DCI normalisees
        $treatments = ActiveTreatments::empty();
        foreach ($activeTreatmentsList as $treatment) {
            $drug = $this->drugRepository->findByCIS($treatment->drug()->cisCode());

            if (null === $drug) {
                $this->logger->warning('Drug not found in catalog, skipping interaction analysis', [
                    'cis_code' => $treatment->drug()->cisCode()->toString(),
                    'patient_id' => $patientId->toString(),
                ]);

                continue;
            }

            $substances = array_values(array_map(
                static fn (ActiveSubstance $s): string => $s->name(),
                $drug->normalizedSubstances,
            ));

            $treatments = $treatments->withTreatment($treatment, $substances);
        }

        // Analyse des interactions via le moteur
        $report = $this->interactionEngine->analyzeAll($patientId, $treatments);

        // Persistence : creation ou mise a jour du rapport
        $existing = $this->interactionReportRepository->ofPatientId($patientId);

        if (null === $existing) {
            $aggregate = PatientInteractionReport::analyze($patientId, $report);
        } else {
            $existing->update($report);
            $aggregate = $existing;
        }

        $this->interactionReportRepository->save($aggregate);
    }
}
