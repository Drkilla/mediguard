<?php

declare(strict_types=1);

namespace App\Tests\Integration\InteractionAnalysis;

use App\DrugCatalog\Domain\Model\DrugInteraction;
use App\DrugCatalog\Domain\Model\Severity;
use App\DrugCatalog\Domain\Port\DrugInteractionRepositoryInterface;
use App\DrugCatalog\Domain\Port\DrugRepositoryInterface;
use App\InteractionAnalysis\Application\Command\AnalyzePatientInteractions\AnalyzePatientInteractionsCommand;
use App\InteractionAnalysis\Domain\Port\InteractionReportRepositoryInterface;
use App\SharedKernel\Domain\ActiveSubstance;
use App\SharedKernel\Domain\CISCode;
use App\SharedKernel\Domain\PatientId;
use App\TherapeuticRecord\Application\Command\AddTreatment\AddTreatmentCommand;
use App\TherapeuticRecord\Domain\Port\PatientTherapeuticRecordRepository;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Test E2E : detection d'interaction malgre le mismatch d'accents BDPM/Thesaurus.
 *
 * Scenario clinique :
 *   - DOMPERIDONE dans la BDPM : normalized_substance = "DOMPÉRIDONE" (avec accent)
 *   - DOMPERIDONE dans le Thesaurus ANSM : "DOMPERIDONE" (sans accent)
 *   - Le patient a un traitement FLUCONAZOLE + un traitement DOMPERIDONE
 *   - L'analyse doit detecter la CI (contre-indication)
 *
 * Ce test reproduit le bug ou le SubstanceNormalizer n'etait pas applique
 * avant les lookups SQL, causant un echec silencieux de la detection.
 */
final class AccentNormalizationE2ETest extends KernelTestCase
{
    private MessageBusInterface $commandBus;
    private Connection $connection;
    private InteractionReportRepositoryInterface $reportRepository;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $commandBus = $container->get('command.bus');
        \assert($commandBus instanceof MessageBusInterface);
        $this->commandBus = $commandBus;

        $connection = $container->get('doctrine.dbal.default_connection');
        \assert($connection instanceof Connection);
        $this->connection = $connection;

        $reportRepository = $container->get(InteractionReportRepositoryInterface::class);
        \assert($reportRepository instanceof InteractionReportRepositoryInterface);
        $this->reportRepository = $reportRepository;

        // Clean slate
        $this->connection->executeStatement('TRUNCATE TABLE event_store RESTART IDENTITY');
        $this->connection->executeStatement('TRUNCATE TABLE drug_interactions RESTART IDENTITY');
        $this->connection->executeStatement('TRUNCATE TABLE therapeutic_class_members');
        $this->connection->executeStatement('DELETE FROM drugs WHERE cis_code IN (\'69990001\', \'69990002\')');

        $this->seedDrugs();
        $this->seedInteractions($container->get(DrugInteractionRepositoryInterface::class));
    }

    /**
     * Le chemin complet : AddTreatment x2 → AnalyzePatientInteractions → CI detectee.
     *
     * Substances : DOMPÉRIDONE (accent, depuis BDPM) + FLUCONAZOLE
     * Interaction attendue : DOMPERIDONE + FLUCONAZOLE = CI (Thesaurus, sans accent)
     */
    #[Test]
    public function it_detects_ci_despite_accent_mismatch_in_full_e2e_path(): void
    {
        $patientId = PatientId::generate()->toString();

        // 1. Ajouter traitement Fluconazole
        $this->commandBus->dispatch(new AddTreatmentCommand(
            patientId: $patientId,
            treatmentId: \Symfony\Component\Uid\Uuid::v4()->toRfc4122(),
            drugCisCode: '69990002',
            drugDenomination: 'FLUCONAZOLE TEST 200 mg, gelule',
            activeSubstances: ['FLUCONAZOLE'],
            posologyDose: '200 mg',
            posologyFrequency: '1 fois par jour',
            posologyRoute: 'orale',
        ));

        // 2. Ajouter traitement Domperidone (substance accentuee depuis la BDPM)
        $this->commandBus->dispatch(new AddTreatmentCommand(
            patientId: $patientId,
            treatmentId: \Symfony\Component\Uid\Uuid::v4()->toRfc4122(),
            drugCisCode: '69990001',
            drugDenomination: 'DOMPERIDONE TEST 10 mg, comprime pellicule',
            activeSubstances: ['DOMPÉRIDONE'],
            posologyDose: '10 mg',
            posologyFrequency: '3 fois par jour',
            posologyRoute: 'orale',
        ));

        // 3. Declencher l'analyse (normalement async, ici on appelle directement le handler)
        $this->commandBus->dispatch(new AnalyzePatientInteractionsCommand($patientId));

        // 4. Verifier le rapport
        $report = $this->reportRepository->ofPatientId(PatientId::fromString($patientId));

        self::assertNotNull($report, 'Le rapport d\'interactions doit exister');

        $interactions = $report->detectedInteractions();

        self::assertNotEmpty($interactions, 'Au moins une interaction doit etre detectee');

        // Chercher la CI impliquant DOMPERIDONE/DOMPÉRIDONE + FLUCONAZOLE
        // Les substances dans DetectedInteraction conservent la forme originale (avec accent)
        $ciFound = false;
        foreach ($interactions as $interaction) {
            $normalizedA = \App\SharedKernel\Domain\SubstanceNormalizer::normalize($interaction->substanceA);
            $normalizedB = \App\SharedKernel\Domain\SubstanceNormalizer::normalize($interaction->substanceB);
            $pair = [$normalizedA, $normalizedB];
            sort($pair);

            if ($pair === ['DOMPERIDONE', 'FLUCONAZOLE']) {
                self::assertSame(Severity::CI, $interaction->severity);
                $ciFound = true;
            }
        }

        self::assertTrue($ciFound, 'La CI DOMPERIDONE + FLUCONAZOLE doit etre detectee malgre l\'accent');
    }

    /**
     * Seed les drugs dans la table drugs.
     *
     * DOMPERIDONE ALMUS : normalized_substances contient "DOMPÉRIDONE" (avec accent, comme la BDPM reelle).
     * FLUCONAZOLE : sans accent.
     */
    private function seedDrugs(): void
    {
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:sP');

        // Domperidone avec accent dans normalized_substances (comme la BDPM)
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO drugs (cis_code, denomination, active_substances, normalized_substances, marketing_status, updated_at)
                VALUES (:cis, :denom, :active::jsonb, :normalized::jsonb, :status, :updated)
            SQL,
            [
                'cis' => '69990001',
                'denom' => 'DOMPERIDONE TEST 10 mg, comprime pellicule',
                'active' => '["DOMPÉRIDONE"]',
                'normalized' => '["DOMPÉRIDONE"]',
                'status' => 'Autorisation active',
                'updated' => $now,
            ],
        );

        // Fluconazole (sans accent)
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO drugs (cis_code, denomination, active_substances, normalized_substances, marketing_status, updated_at)
                VALUES (:cis, :denom, :active::jsonb, :normalized::jsonb, :status, :updated)
            SQL,
            [
                'cis' => '69990002',
                'denom' => 'FLUCONAZOLE TEST 200 mg, gelule',
                'active' => '["FLUCONAZOLE"]',
                'normalized' => '["FLUCONAZOLE"]',
                'status' => 'Autorisation active',
                'updated' => $now,
            ],
        );
    }

    /**
     * Seed l'interaction dans drug_interactions : DOMPERIDONE (sans accent) + FLUCONAZOLE = CI.
     *
     * C'est le format reel du Thesaurus ANSM : pas d'accents.
     */
    private function seedInteractions(DrugInteractionRepositoryInterface $repo): void
    {
        $repo->save(new DrugInteraction(
            null,
            'DOMPERIDONE',
            'FLUCONAZOLE',
            Severity::CI,
            'Risque majore de troubles du rythme ventriculaire, notamment de torsades de pointes.',
            null,
            'Contre-indication.',
        ));
    }
}
