<?php

declare(strict_types=1);

namespace App\Tests\Unit\InteractionAnalysis\Domain\Model;

use App\DrugCatalog\Domain\Model\Severity;
use App\InteractionAnalysis\Domain\Event\CriticalInteractionDetected;
use App\InteractionAnalysis\Domain\Event\InteractionAnalysisCompleted;
use App\InteractionAnalysis\Domain\Event\InteractionAnalysisUpdated;
use App\InteractionAnalysis\Domain\Event\NewCriticalInteractionFound;
use App\InteractionAnalysis\Domain\Model\DetectedInteraction;
use App\InteractionAnalysis\Domain\Model\InteractionReport;
use App\InteractionAnalysis\Domain\Model\MatchType;
use App\InteractionAnalysis\Domain\Model\PatientInteractionReport;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\EventStream;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires pour PatientInteractionReport — Aggregate Root du Interaction Analysis BC.
 *
 * Verifie le comportement de analyze() et update() :
 * emission d'events, detection de critiques, comparaison entre rapports.
 */
final class PatientInteractionReportTest extends TestCase
{
    // -----------------------------------------------------------------------
    // analyze() — premiere analyse
    // -----------------------------------------------------------------------

    #[Test]
    public function it_emits_interaction_analysis_completed_when_analyzing_with_interactions(): void
    {
        $patientId = PatientId::generate();
        $report = $this->reportWithWarfarineFluconazole($patientId);

        $aggregate = PatientInteractionReport::analyze($patientId, $report);

        $events = $aggregate->uncommittedEvents();

        // InteractionAnalysisCompleted + CriticalInteractionDetected (CI)
        $completed = $this->findEvent($events, InteractionAnalysisCompleted::class);
        self::assertNotNull($completed);
        self::assertSame($patientId->toString(), $completed->patientId()->toString());
        self::assertSame(1, $completed->interactionCount());
        self::assertSame(Severity::CI, $completed->maxSeverity());
        self::assertSame('interaction_analysis_completed', $completed->eventName());
    }

    #[Test]
    public function it_emits_critical_interaction_detected_when_report_contains_ci(): void
    {
        $patientId = PatientId::generate();
        $report = $this->reportWithWarfarineFluconazole($patientId);

        $aggregate = PatientInteractionReport::analyze($patientId, $report);

        $events = $aggregate->uncommittedEvents();
        $critical = $this->findEvent($events, CriticalInteractionDetected::class);

        self::assertNotNull($critical);
        self::assertSame('warfarine', $critical->substanceA());
        self::assertSame('fluconazole', $critical->substanceB());
        self::assertSame(Severity::CI, $critical->severity());
        self::assertSame('critical_interaction_detected', $critical->eventName());
    }

    #[Test]
    public function it_emits_critical_for_ad_severity(): void
    {
        $patientId = PatientId::generate();
        $interaction = new DetectedInteraction(
            'simvastatine',
            'amiodarone',
            Severity::AD,
            'Risque de rhabdomyolyse',
            'Inhibition CYP3A4',
            'Reduire la dose de simvastatine',
            MatchType::DIRECT,
        );
        $report = new InteractionReport($patientId, new \DateTimeImmutable(), [$interaction]);

        $aggregate = PatientInteractionReport::analyze($patientId, $report);

        $critical = $this->findEvent($aggregate->uncommittedEvents(), CriticalInteractionDetected::class);
        self::assertNotNull($critical);
        self::assertSame(Severity::AD, $critical->severity());
    }

    #[Test]
    public function it_emits_only_completed_when_no_interactions(): void
    {
        $patientId = PatientId::generate();
        $report = new InteractionReport($patientId, new \DateTimeImmutable(), []);

        $aggregate = PatientInteractionReport::analyze($patientId, $report);

        $events = $aggregate->uncommittedEvents();
        self::assertCount(1, $events);

        $completed = $events[0];
        self::assertInstanceOf(InteractionAnalysisCompleted::class, $completed);
        self::assertSame(0, $completed->interactionCount());
        self::assertNull($completed->maxSeverity());
    }

    #[Test]
    public function it_does_not_emit_critical_for_pe_severity(): void
    {
        $patientId = PatientId::generate();
        $interaction = new DetectedInteraction(
            'paracetamol',
            'warfarine',
            Severity::PE,
            'Surveillance INR',
            null,
            'Controler INR plus frequemment',
            MatchType::DIRECT,
        );
        $report = new InteractionReport($patientId, new \DateTimeImmutable(), [$interaction]);

        $aggregate = PatientInteractionReport::analyze($patientId, $report);

        $events = $aggregate->uncommittedEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(InteractionAnalysisCompleted::class, $events[0]);
    }

    // -----------------------------------------------------------------------
    // update() — re-analyse apres changement de traitement
    // -----------------------------------------------------------------------

    #[Test]
    public function it_emits_analysis_updated_on_update(): void
    {
        $patientId = PatientId::generate();
        $firstReport = new InteractionReport($patientId, new \DateTimeImmutable(), []);
        $aggregate = PatientInteractionReport::analyze($patientId, $firstReport);
        $aggregate->flushEvents();

        $newInteraction = new DetectedInteraction(
            'paracetamol',
            'warfarine',
            Severity::PE,
            'Surveillance INR',
            null,
            'Controler INR',
            MatchType::DIRECT,
        );
        $secondReport = new InteractionReport($patientId, new \DateTimeImmutable(), [$newInteraction]);

        $aggregate->update($secondReport);

        $events = $aggregate->uncommittedEvents();
        $updated = $this->findEvent($events, InteractionAnalysisUpdated::class);
        self::assertNotNull($updated);
        self::assertSame(1, $updated->newCount());
        self::assertSame(0, $updated->previousCount());
        self::assertSame(Severity::PE, $updated->maxSeverity());
        self::assertSame('interaction_analysis_updated', $updated->eventName());
    }

    #[Test]
    public function it_emits_new_critical_interaction_found_when_new_ci_appears_on_update(): void
    {
        $patientId = PatientId::generate();

        // Premiere analyse : une PE (pas critique)
        $peInteraction = new DetectedInteraction(
            'paracetamol',
            'warfarine',
            Severity::PE,
            'Surveillance INR',
            null,
            'Controler INR',
            MatchType::DIRECT,
        );
        $firstReport = new InteractionReport($patientId, new \DateTimeImmutable(), [$peInteraction]);
        $aggregate = PatientInteractionReport::analyze($patientId, $firstReport);
        $aggregate->flushEvents();

        // Update : ajout Fluconazole → nouvelle CI
        $ciInteraction = new DetectedInteraction(
            'warfarine',
            'fluconazole',
            Severity::CI,
            'Hemorragie potentiellement fatale',
            'Inhibition CYP2C9',
            'Association contre-indiquee',
            MatchType::DIRECT,
        );
        $secondReport = new InteractionReport(
            $patientId,
            new \DateTimeImmutable(),
            [$peInteraction, $ciInteraction],
        );

        $aggregate->update($secondReport);

        $events = $aggregate->uncommittedEvents();
        $newCritical = $this->findEvent($events, NewCriticalInteractionFound::class);
        self::assertNotNull($newCritical);
        self::assertSame('warfarine', $newCritical->substanceA());
        self::assertSame('fluconazole', $newCritical->substanceB());
        self::assertSame(Severity::CI, $newCritical->severity());
        self::assertSame('new_critical_interaction_found', $newCritical->eventName());
    }

    #[Test]
    public function it_does_not_emit_new_critical_when_ci_already_existed(): void
    {
        $patientId = PatientId::generate();

        $ciInteraction = new DetectedInteraction(
            'warfarine',
            'fluconazole',
            Severity::CI,
            'Hemorragie potentiellement fatale',
            'Inhibition CYP2C9',
            'Association contre-indiquee',
            MatchType::DIRECT,
        );
        $firstReport = new InteractionReport($patientId, new \DateTimeImmutable(), [$ciInteraction]);
        $aggregate = PatientInteractionReport::analyze($patientId, $firstReport);
        $aggregate->flushEvents();

        // Update avec la meme CI : pas de NewCriticalInteractionFound
        $secondReport = new InteractionReport($patientId, new \DateTimeImmutable(), [$ciInteraction]);

        $aggregate->update($secondReport);

        $events = $aggregate->uncommittedEvents();
        $newCritical = $this->findEvent($events, NewCriticalInteractionFound::class);
        self::assertNull($newCritical);

        // Mais InteractionAnalysisUpdated est bien emis
        $updated = $this->findEvent($events, InteractionAnalysisUpdated::class);
        self::assertNotNull($updated);
    }

    // -----------------------------------------------------------------------
    // Reconstitution depuis EventStream
    // -----------------------------------------------------------------------

    #[Test]
    public function it_reconstitutes_from_event_stream(): void
    {
        $patientId = PatientId::generate();
        $report = $this->reportWithWarfarineFluconazole($patientId);

        $aggregate = PatientInteractionReport::analyze($patientId, $report);
        $historicalEvents = $aggregate->uncommittedEvents();

        $reconstituted = PatientInteractionReport::reconstituteFrom(
            new EventStream($historicalEvents),
        );

        self::assertSame($patientId->toString(), $reconstituted->aggregateId());
        self::assertCount(1, $reconstituted->detectedInteractions());
        self::assertEmpty($reconstituted->uncommittedEvents());
        self::assertSame(\count($historicalEvents), $reconstituted->aggregateVersion());
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function reportWithWarfarineFluconazole(PatientId $patientId): InteractionReport
    {
        $interaction = new DetectedInteraction(
            'warfarine',
            'fluconazole',
            Severity::CI,
            'Hemorragie potentiellement fatale',
            'Inhibition CYP2C9',
            'Association contre-indiquee',
            MatchType::DIRECT,
        );

        return new InteractionReport($patientId, new \DateTimeImmutable(), [$interaction]);
    }

    /**
     * @template T of object
     * @param array<int, mixed> $events
     * @param class-string<T> $class
     * @return T|null
     */
    private function findEvent(array $events, string $class): ?object
    {
        foreach ($events as $event) {
            if ($event instanceof $class) {
                return $event;
            }
        }

        return null;
    }
}
