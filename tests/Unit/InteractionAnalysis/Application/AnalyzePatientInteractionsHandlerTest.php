<?php

declare(strict_types=1);

namespace App\Tests\Unit\InteractionAnalysis\Application;

use App\DrugCatalog\Domain\Model\Drug;
use App\DrugCatalog\Domain\Model\MarketingStatus;
use App\DrugCatalog\Domain\Model\Severity;
use App\DrugCatalog\Domain\Port\DrugRepositoryInterface;
use App\InteractionAnalysis\Application\Command\AnalyzePatientInteractions\AnalyzePatientInteractionsCommand;
use App\InteractionAnalysis\Application\Command\AnalyzePatientInteractions\AnalyzePatientInteractionsHandler;
use App\InteractionAnalysis\Domain\Event\InteractionAnalysisCompleted;
use App\InteractionAnalysis\Domain\Event\InteractionAnalysisUpdated;
use App\InteractionAnalysis\Domain\Model\ActiveTreatments;
use App\InteractionAnalysis\Domain\Model\DetectedInteraction;
use App\InteractionAnalysis\Domain\Model\InteractionReport;
use App\InteractionAnalysis\Domain\Model\MatchType;
use App\InteractionAnalysis\Domain\Model\PatientInteractionReport;
use App\InteractionAnalysis\Domain\Port\InteractionReportRepositoryInterface;
use App\InteractionAnalysis\Domain\Service\InteractionEngine;
use App\SharedKernel\Domain\ActiveSubstance;
use App\SharedKernel\Domain\CISCode;
use App\SharedKernel\Domain\PatientId;
use App\Tests\Mother\DrugReferenceMother;
use App\Tests\Mother\PosologyMother;
use App\TherapeuticRecord\Domain\Model\PatientTherapeuticRecord;
use App\TherapeuticRecord\Domain\Model\TreatmentId;
use App\TherapeuticRecord\Domain\Port\PatientTherapeuticRecordRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

final class AnalyzePatientInteractionsHandlerTest extends TestCase
{
    private InMemoryPatientTherapeuticRecordRepository $therapeuticRecordRepository;
    private InMemoryDrugRepository $drugRepository;
    private StubInteractionEngine $interactionEngine;
    private InMemoryInteractionReportRepository $interactionReportRepository;
    private SpyLogger $logger;
    private AnalyzePatientInteractionsHandler $handler;

    protected function setUp(): void
    {
        $this->therapeuticRecordRepository = new InMemoryPatientTherapeuticRecordRepository();
        $this->drugRepository = new InMemoryDrugRepository();
        $this->interactionEngine = new StubInteractionEngine();
        $this->interactionReportRepository = new InMemoryInteractionReportRepository();
        $this->logger = new SpyLogger();

        $this->handler = new AnalyzePatientInteractionsHandler(
            $this->therapeuticRecordRepository,
            $this->drugRepository,
            $this->interactionEngine,
            $this->interactionReportRepository,
            $this->logger,
        );
    }

    #[Test]
    public function it_creates_report_when_no_existing_report(): void
    {
        // Given — Patient avec Warfarine + Fluconazole actifs
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecord::create($patientId);
        $record->addTreatment(
            TreatmentId::generate(),
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(),
        );
        $record->addTreatment(
            TreatmentId::generate(),
            DrugReferenceMother::fluconazole(),
            PosologyMother::fluconazole(),
        );
        $record->flushEvents();
        $this->therapeuticRecordRepository->save($record);

        // Drug Catalog avec les deux medicaments et leurs DCI normalisees
        $this->drugRepository->add(self::warfarineDrug());
        $this->drugRepository->add(self::fluconazoleDrug());

        // InteractionEngine va detecter une interaction PE
        $expectedReport = new InteractionReport(
            $patientId,
            new \DateTimeImmutable(),
            [self::warfarineFluconazoleInteraction()],
        );
        $this->interactionEngine->willReturn($expectedReport);

        // Pas de rapport existant dans le repo

        // When
        ($this->handler)(new AnalyzePatientInteractionsCommand(
            patientId: $patientId->toString(),
        ));

        // Then — un rapport a ete persiste
        $savedReport = $this->interactionReportRepository->ofPatientId($patientId);
        self::assertNotNull($savedReport);
        self::assertCount(1, $savedReport->detectedInteractions());
        self::assertSame('WARFARINE', $savedReport->detectedInteractions()[0]->substanceA);
        self::assertSame('FLUCONAZOLE', $savedReport->detectedInteractions()[0]->substanceB);

        // Verifie que InteractionAnalysisCompleted a ete emis
        $events = $this->interactionReportRepository->uncommittedEventsFor($patientId);
        $completedEvents = array_filter(
            $events,
            static fn (object $e): bool => $e instanceof InteractionAnalysisCompleted,
        );
        self::assertCount(1, $completedEvents);
    }

    #[Test]
    public function it_updates_existing_report_when_report_already_exists(): void
    {
        // Given — Un rapport existant (premiere analyse deja faite)
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecord::create($patientId);
        $record->addTreatment(
            TreatmentId::generate(),
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(),
        );
        $record->addTreatment(
            TreatmentId::generate(),
            DrugReferenceMother::fluconazole(),
            PosologyMother::fluconazole(),
        );
        $record->flushEvents();
        $this->therapeuticRecordRepository->save($record);

        $this->drugRepository->add(self::warfarineDrug());
        $this->drugRepository->add(self::fluconazoleDrug());

        // Premiere analyse — cree le rapport
        $firstReport = new InteractionReport(
            $patientId,
            new \DateTimeImmutable(),
            [self::warfarineFluconazoleInteraction()],
        );
        $existingReport = PatientInteractionReport::analyze($patientId, $firstReport);
        $this->interactionReportRepository->save($existingReport);

        // Le moteur retourne le meme rapport pour la re-analyse
        $updatedReport = new InteractionReport(
            $patientId,
            new \DateTimeImmutable(),
            [self::warfarineFluconazoleInteraction()],
        );
        $this->interactionEngine->willReturn($updatedReport);

        // When — re-analyse
        ($this->handler)(new AnalyzePatientInteractionsCommand(
            patientId: $patientId->toString(),
        ));

        // Then — le rapport a ete mis a jour (update, pas analyze)
        $savedReport = $this->interactionReportRepository->ofPatientId($patientId);
        self::assertNotNull($savedReport);

        $events = $this->interactionReportRepository->uncommittedEventsFor($patientId);
        $updatedEvents = array_filter(
            $events,
            static fn (object $e): bool => $e instanceof InteractionAnalysisUpdated,
        );
        self::assertCount(1, $updatedEvents);
    }

    #[Test]
    public function it_handles_patient_with_no_active_treatments(): void
    {
        // Given — Patient existe mais aucun traitement actif
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecord::create($patientId);
        $record->flushEvents();
        $this->therapeuticRecordRepository->save($record);

        // InteractionEngine recoit un ActiveTreatments vide → rapport vide
        $emptyReport = new InteractionReport(
            $patientId,
            new \DateTimeImmutable(),
            [],
        );
        $this->interactionEngine->willReturn($emptyReport);

        // When
        ($this->handler)(new AnalyzePatientInteractionsCommand(
            patientId: $patientId->toString(),
        ));

        // Then — rapport cree avec 0 interactions
        $savedReport = $this->interactionReportRepository->ofPatientId($patientId);
        self::assertNotNull($savedReport);
        self::assertCount(0, $savedReport->detectedInteractions());
    }

    #[Test]
    public function it_skips_treatments_with_unknown_drugs(): void
    {
        // Given — Patient avec Warfarine (connue) + un medicament inconnu au DrugCatalog
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecord::create($patientId);
        $record->addTreatment(
            TreatmentId::generate(),
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(),
        );
        // Medicament inconnu — CIS absent du DrugCatalog
        $record->addTreatment(
            TreatmentId::generate(),
            DrugReferenceMother::amoxicilline(),
            PosologyMother::standard(),
        );
        $record->flushEvents();
        $this->therapeuticRecordRepository->save($record);

        // Seule Warfarine est dans le Drug Catalog
        $this->drugRepository->add(self::warfarineDrug());
        // Amoxicilline (CIS 60002222) n'est PAS dans le DrugCatalog

        // Le moteur retourne un rapport vide (une seule substance, pas d'interaction)
        $reportWithOneSubstance = new InteractionReport(
            $patientId,
            new \DateTimeImmutable(),
            [],
        );
        $this->interactionEngine->willReturn($reportWithOneSubstance);

        // When — pas de crash malgre le medicament inconnu
        ($this->handler)(new AnalyzePatientInteractionsCommand(
            patientId: $patientId->toString(),
        ));

        // Then — rapport cree, le medicament inconnu a ete ignore
        $savedReport = $this->interactionReportRepository->ofPatientId($patientId);
        self::assertNotNull($savedReport);

        // Verifie que le moteur a recu seulement les traitements connus
        $receivedTreatments = $this->interactionEngine->lastReceivedTreatments();
        self::assertNotNull($receivedTreatments);
        self::assertSame(1, $receivedTreatments->count());

        // Verifie qu'un warning a ete logue pour le medicament inconnu
        $warnings = $this->logger->warningsLogged();
        self::assertCount(1, $warnings);
        self::assertSame('Drug not found in catalog, skipping interaction analysis', $warnings[0]['message']);
        self::assertSame('60002222', $warnings[0]['context']['cis_code']);
    }

    // -----------------------------------------------------------------------
    // Helpers — Drug Catalog fixtures
    // -----------------------------------------------------------------------

    private static function warfarineDrug(): Drug
    {
        return new Drug(
            cisCode: CISCode::fromString('60001234'),
            denomination: 'COUMADINE 5 mg, comprime secable',
            activeSubstances: [ActiveSubstance::fromString('Warfarine sodique')],
            normalizedSubstances: [ActiveSubstance::fromString('WARFARINE')],
            atcCode: 'B01AA03',
            administrationRoutes: ['Orale'],
            marketingStatus: MarketingStatus::ACTIVE,
            updatedAt: new \DateTimeImmutable(),
        );
    }

    private static function fluconazoleDrug(): Drug
    {
        return new Drug(
            cisCode: CISCode::fromString('60005678'),
            denomination: 'FLUCONAZOLE 200 mg, gelule',
            activeSubstances: [ActiveSubstance::fromString('Fluconazole')],
            normalizedSubstances: [ActiveSubstance::fromString('FLUCONAZOLE')],
            atcCode: 'J02AC01',
            administrationRoutes: ['Orale'],
            marketingStatus: MarketingStatus::ACTIVE,
            updatedAt: new \DateTimeImmutable(),
        );
    }

    private static function warfarineFluconazoleInteraction(): DetectedInteraction
    {
        return new DetectedInteraction(
            substanceA: 'WARFARINE',
            substanceB: 'FLUCONAZOLE',
            severity: Severity::PE,
            clinicalRisk: 'Augmentation effet anticoagulant',
            mechanism: 'Inhibition CYP2C9',
            recommendation: 'Surveillance INR',
            matchType: MatchType::DIRECT,
        );
    }
}

// -----------------------------------------------------------------------
// InMemory / Stub implementations — test doubles
// -----------------------------------------------------------------------

/**
 * @internal Test double
 */
final class InMemoryPatientTherapeuticRecordRepository implements PatientTherapeuticRecordRepository
{
    /** @var array<string, PatientTherapeuticRecord> */
    private array $records = [];

    public function save(PatientTherapeuticRecord $record): void
    {
        $this->records[$record->aggregateId()] = $record;
    }

    public function ofId(PatientId $patientId): ?PatientTherapeuticRecord
    {
        return $this->records[$patientId->toString()] ?? null;
    }
}

/**
 * @internal Test double
 */
final class InMemoryDrugRepository implements DrugRepositoryInterface
{
    /** @var array<string, Drug> */
    private array $drugs = [];

    public function add(Drug $drug): void
    {
        $this->drugs[$drug->cisCode->toString()] = $drug;
    }

    public function save(Drug $drug): void
    {
        $this->drugs[$drug->cisCode->toString()] = $drug;
    }

    public function findByCIS(CISCode $cisCode): ?Drug
    {
        return $this->drugs[$cisCode->toString()] ?? null;
    }

    public function searchByName(string $query, int $limit = 20): array
    {
        return [];
    }

    public function findBySubstance(ActiveSubstance $substance): array
    {
        return [];
    }

    public function findByNormalizedSubstance(ActiveSubstance $substance): array
    {
        return [];
    }
}

/**
 * @internal Test double — stub qui retourne un InteractionReport preconfigure
 */
final class StubInteractionEngine implements InteractionEngine
{
    private ?InteractionReport $stubbedReport = null;
    private ?ActiveTreatments $lastReceivedTreatments = null;

    public function willReturn(InteractionReport $report): void
    {
        $this->stubbedReport = $report;
    }

    public function lastReceivedTreatments(): ?ActiveTreatments
    {
        return $this->lastReceivedTreatments;
    }

    public function analyzeAll(PatientId $patientId, ActiveTreatments $treatments): InteractionReport
    {
        $this->lastReceivedTreatments = $treatments;

        if (null === $this->stubbedReport) {
            return new InteractionReport($patientId, new \DateTimeImmutable(), []);
        }

        return $this->stubbedReport;
    }

    public function analyzeIncremental(
        PatientId $patientId,
        ActiveTreatments $existing,
        \App\TherapeuticRecord\Domain\Model\Treatment $newTreatment,
    ): InteractionReport {
        $this->lastReceivedTreatments = $existing;

        if (null === $this->stubbedReport) {
            return new InteractionReport($patientId, new \DateTimeImmutable(), []);
        }

        return $this->stubbedReport;
    }
}

/**
 * @internal Test double — spy logger capturant les messages logues
 */
final class SpyLogger extends AbstractLogger
{
    /** @var list<array{message: string, context: array<string, mixed>}> */
    private array $warnings = [];

    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        if ('warning' === $level) {
            $this->warnings[] = ['message' => (string) $message, 'context' => $context];
        }
    }

    /**
     * @return list<array{message: string, context: array<string, mixed>}>
     */
    public function warningsLogged(): array
    {
        return $this->warnings;
    }
}

/**
 * @internal Test double — InMemory repo pour PatientInteractionReport
 */
final class InMemoryInteractionReportRepository implements InteractionReportRepositoryInterface
{
    /** @var array<string, PatientInteractionReport> */
    private array $reports = [];

    /** @var array<string, list<object>> */
    private array $uncommittedEvents = [];

    public function save(PatientInteractionReport $report): void
    {
        $id = $report->aggregateId();
        // Capture les uncommitted events AVANT flush
        $this->uncommittedEvents[$id] = array_merge(
            $this->uncommittedEvents[$id] ?? [],
            $report->uncommittedEvents(),
        );
        $report->flushEvents();
        $this->reports[$id] = $report;
    }

    public function ofPatientId(PatientId $patientId): ?PatientInteractionReport
    {
        return $this->reports[$patientId->toString()] ?? null;
    }

    /**
     * Helper de test — evenements captures lors des save().
     *
     * @return list<object>
     */
    public function uncommittedEventsFor(PatientId $patientId): array
    {
        return $this->uncommittedEvents[$patientId->toString()] ?? [];
    }
}
