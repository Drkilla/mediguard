<?php

declare(strict_types=1);

namespace App\Tests\Unit\TherapeuticRecord\Domain\Model;

use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\Domain\UserId;
use App\SharedKernel\EventSourcing\EventStream;
use App\Tests\Mother\DrugReferenceMother;
use App\Tests\Mother\PatientTherapeuticRecordMother;
use App\Tests\Mother\PosologyMother;
use App\TherapeuticRecord\Domain\Event\TreatmentStopped;
use App\TherapeuticRecord\Domain\Exception\TreatmentAlreadyStoppedException;
use App\TherapeuticRecord\Domain\Exception\TreatmentNotFoundException;
use App\TherapeuticRecord\Domain\Model\PatientTherapeuticRecord;
use App\TherapeuticRecord\Domain\Model\StopReason;
use App\TherapeuticRecord\Domain\Model\TreatmentId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires pour PatientTherapeuticRecord::stopTreatment().
 *
 * Comportements testes :
 * - Arret nominal d'un traitement actif (Warfarine)
 * - Emission du Domain Event TreatmentStopped
 * - Arret d'un traitement parmi plusieurs (Warfarine + Paracetamol)
 * - Rejet si le traitement n'existe pas dans le bilan
 * - Rejet si le traitement est deja arrete
 * - Reconstitution depuis EventStream apres arret
 */
final class StopTreatmentTest extends TestCase
{
    // -----------------------------------------------------------------------
    // Arret nominal — Warfarine
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_remove_warfarine_from_active_treatments_when_stopped(): void
    {
        // Given
        $fixture = PatientTherapeuticRecordMother::withWarfarineAndParacetamol();
        $record = $fixture->record;
        $warfarineId = $fixture->treatmentIds['warfarine'];
        $reason = StopReason::fromString('Risque hemorragique majeur sous surveillance INR');
        $stoppedBy = UserId::generate();

        // When
        $record->stopTreatment($warfarineId, $reason, $stoppedBy);

        // Then
        $activeTreatments = $record->activeTreatments();
        self::assertCount(1, $activeTreatments);

        $remainingDrugCodes = array_map(
            static fn ($t) => $t->drug()->cisCode()->toString(),
            $activeTreatments,
        );
        self::assertNotContains('60001234', $remainingDrugCodes); // Warfarine absente
        self::assertContains('60009012', $remainingDrugCodes);    // Paracetamol reste
    }

    // -----------------------------------------------------------------------
    // Emission du Domain Event TreatmentStopped
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_emit_treatment_stopped_event_when_treatment_is_stopped(): void
    {
        // Given
        $patientId = PatientId::generate();
        $fixture = PatientTherapeuticRecordMother::withWarfarineAndParacetamol($patientId);
        $record = $fixture->record;
        $warfarineId = $fixture->treatmentIds['warfarine'];
        $reason = StopReason::fromString('Effet indesirable hepatique severe');
        $stoppedBy = UserId::generate();

        // When
        $record->stopTreatment($warfarineId, $reason, $stoppedBy);

        // Then
        $events = $record->uncommittedEvents();
        self::assertCount(1, $events);

        $event = $events[0];
        self::assertInstanceOf(TreatmentStopped::class, $event);
        self::assertTrue($event->patientId()->equals($patientId));
        self::assertTrue($event->treatmentId()->equals($warfarineId));
        self::assertSame('Effet indesirable hepatique severe', $event->stopReason()->reason());
        self::assertTrue($event->stoppedBy()->equals($stoppedBy));
        self::assertSame('treatment_stopped', $event->eventName());
        self::assertInstanceOf(\DateTimeImmutable::class, $event->occurredOn());
    }

    // -----------------------------------------------------------------------
    // Arret d'un traitement parmi plusieurs — Paracetamol reste actif
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_keep_paracetamol_active_when_only_warfarine_is_stopped(): void
    {
        // Given
        $fixture = PatientTherapeuticRecordMother::withWarfarineAndParacetamol();
        $record = $fixture->record;
        $warfarineId = $fixture->treatmentIds['warfarine'];
        $reason = StopReason::fromString('Relais par anticoagulant oral direct');
        $stoppedBy = UserId::generate();

        // When
        $record->stopTreatment($warfarineId, $reason, $stoppedBy);

        // Then
        $activeTreatments = $record->activeTreatments();
        self::assertCount(1, $activeTreatments);
        self::assertTrue($activeTreatments[0]->isActive());
        self::assertSame('60009012', $activeTreatments[0]->drug()->cisCode()->toString());
    }

    // -----------------------------------------------------------------------
    // Rejet — traitement inexistant
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_throw_exception_when_stopping_nonexistent_treatment(): void
    {
        // Given
        $record = PatientTherapeuticRecordMother::empty();
        $unknownId = TreatmentId::generate();
        $reason = StopReason::fromString('Motif d arret pour traitement inconnu');
        $stoppedBy = UserId::generate();

        // Then
        $this->expectException(TreatmentNotFoundException::class);

        // When
        $record->stopTreatment($unknownId, $reason, $stoppedBy);
    }

    // -----------------------------------------------------------------------
    // Rejet — traitement deja arrete
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_throw_exception_when_stopping_already_stopped_treatment(): void
    {
        // Given
        $fixture = PatientTherapeuticRecordMother::withWarfarineAndParacetamol();
        $record = $fixture->record;
        $warfarineId = $fixture->treatmentIds['warfarine'];
        $reason = StopReason::fromString('Risque hemorragique majeur sous surveillance INR');
        $stoppedBy = UserId::generate();

        $record->stopTreatment($warfarineId, $reason, $stoppedBy);
        $record->flushEvents();

        $secondReason = StopReason::fromString('Tentative de second arret du meme traitement');

        // Then
        $this->expectException(TreatmentAlreadyStoppedException::class);

        // When
        $record->stopTreatment($warfarineId, $secondReason, $stoppedBy);
    }

    // -----------------------------------------------------------------------
    // Reconstitution depuis EventStream apres arret
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_reconstitute_with_no_active_treatments_after_stop_from_event_stream(): void
    {
        // Given — creer un bilan, ajouter Warfarine, arreter Warfarine
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecord::create($patientId);

        $warfarineId = TreatmentId::generate();
        $record->addTreatment(
            $warfarineId,
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(),
        );

        $reason = StopReason::fromString('Arret definitif pour relais heparine');
        $stoppedBy = UserId::generate();
        $record->stopTreatment($warfarineId, $reason, $stoppedBy);

        $historicalEvents = $record->uncommittedEvents();

        // When — reconstitution depuis l'EventStream
        $reconstituted = PatientTherapeuticRecord::reconstituteFrom(
            new EventStream($historicalEvents),
        );

        // Then
        self::assertSame($patientId->toString(), $reconstituted->aggregateId());
        self::assertEmpty($reconstituted->activeTreatments());
        self::assertEmpty($reconstituted->uncommittedEvents());
        self::assertSame(count($historicalEvents), $reconstituted->aggregateVersion());
    }
}
