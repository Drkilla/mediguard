<?php

declare(strict_types=1);

namespace App\Tests\Unit\TherapeuticRecord\Domain\Model;

use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\EventStream;
use App\Tests\Mother\DrugReferenceMother;
use App\Tests\Mother\PatientTherapeuticRecordMother;
use App\Tests\Mother\PosologyMother;
use App\TherapeuticRecord\Domain\Event\TherapeuticRecordCreated;
use App\TherapeuticRecord\Domain\Event\TreatmentAdded;
use App\TherapeuticRecord\Domain\Exception\DuplicateTreatmentException;
use App\TherapeuticRecord\Domain\Model\PatientTherapeuticRecord;
use App\TherapeuticRecord\Domain\Model\TreatmentId;
use App\TherapeuticRecord\Domain\Model\TreatmentStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires pour PatientTherapeuticRecord — Aggregate Root du Therapeutic Record BC.
 *
 * Verifie le comportement de addTreatment() :
 * ajout nominal, polymedicamentation, detection de doublons, emission d'events,
 * et reconstitution depuis un EventStream.
 */
final class PatientTherapeuticRecordTest extends TestCase
{
    // -----------------------------------------------------------------------
    // Creation du bilan
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_have_no_active_treatments_when_created(): void
    {
        // Given / When
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecord::create($patientId);

        // Then
        self::assertSame($patientId->toString(), $record->aggregateId());
        self::assertEmpty($record->activeTreatments());

        $events = $record->uncommittedEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(TherapeuticRecordCreated::class, $events[0]);
    }

    // -----------------------------------------------------------------------
    // Ajout d'un traitement nominal
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_add_warfarine_treatment_when_record_is_empty(): void
    {
        // Given
        $record = PatientTherapeuticRecordMother::empty();
        $treatmentId = TreatmentId::generate();
        $warfarine = DrugReferenceMother::warfarine();
        $posology = PosologyMother::warfarine();

        // When
        $record->addTreatment($treatmentId, $warfarine, $posology);

        // Then
        $activeTreatments = $record->activeTreatments();
        self::assertCount(1, $activeTreatments);

        $treatment = $activeTreatments[0];
        self::assertTrue($treatment->id()->equals($treatmentId));
        self::assertTrue($treatment->drug()->equals($warfarine));
        self::assertSame(TreatmentStatus::Active, $treatment->status());
        self::assertTrue($treatment->isActive());
    }

    // -----------------------------------------------------------------------
    // Emission du Domain Event TreatmentAdded
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_emit_treatment_added_event_when_treatment_is_added(): void
    {
        // Given
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecordMother::empty($patientId);
        $treatmentId = TreatmentId::generate();
        $warfarine = DrugReferenceMother::warfarine();
        $posology = PosologyMother::warfarine();

        // When
        $record->addTreatment($treatmentId, $warfarine, $posology);

        // Then
        $events = $record->uncommittedEvents();
        self::assertCount(1, $events);

        $event = $events[0];
        self::assertInstanceOf(TreatmentAdded::class, $event);
        self::assertTrue($event->patientId()->equals($patientId));
        self::assertTrue($event->treatmentId()->equals($treatmentId));
        self::assertTrue($event->drugReference()->equals($warfarine));
        self::assertSame('treatment_added', $event->eventName());
        self::assertInstanceOf(\DateTimeImmutable::class, $event->occurredOn());
    }

    // -----------------------------------------------------------------------
    // Polymedicamentation — ajout de Paracetamol a un bilan contenant Warfarine
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_have_two_active_treatments_when_paracetamol_added_to_warfarine_record(): void
    {
        // Given — bilan avec Warfarine deja active (events flushed)
        $record = PatientTherapeuticRecordMother::withWarfarine();
        $treatmentId = TreatmentId::generate();
        $paracetamol = DrugReferenceMother::paracetamol();
        $posology = PosologyMother::paracetamol();

        // When
        $record->addTreatment($treatmentId, $paracetamol, $posology);

        // Then
        $activeTreatments = $record->activeTreatments();
        self::assertCount(2, $activeTreatments);

        $drugCodes = array_map(
            static fn ($t) => $t->drug()->cisCode()->toString(),
            $activeTreatments,
        );
        self::assertContains('60001234', $drugCodes); // Warfarine
        self::assertContains('60009012', $drugCodes); // Paracetamol
    }

    // -----------------------------------------------------------------------
    // Rejet de doublon — meme CISCode actif
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_reject_duplicate_when_same_active_drug_is_added_twice(): void
    {
        // Given — bilan avec Warfarine deja active
        $record = PatientTherapeuticRecordMother::withWarfarine();
        $newTreatmentId = TreatmentId::generate();
        $warfarineAgain = DrugReferenceMother::warfarine();
        $posology = PosologyMother::warfarine();

        // Then — exception attendue AVANT le When (PHPUnit convention)
        $this->expectException(DuplicateTreatmentException::class);

        // When
        $record->addTreatment($newTreatmentId, $warfarineAgain, $posology);
    }

    // -----------------------------------------------------------------------
    // Reconstitution depuis EventStream
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_reconstitute_record_with_two_treatments_from_event_stream(): void
    {
        // Given — on cree un bilan avec 2 traitements pour capturer les events
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecord::create($patientId);

        $warfarineId = TreatmentId::generate();
        $paracetamolId = TreatmentId::generate();

        $record->addTreatment(
            $warfarineId,
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(),
        );
        $record->addTreatment(
            $paracetamolId,
            DrugReferenceMother::paracetamol(),
            PosologyMother::paracetamol(),
        );

        $historicalEvents = $record->uncommittedEvents();

        // When — reconstitution depuis l'EventStream
        $reconstituted = PatientTherapeuticRecord::reconstituteFrom(
            new EventStream($historicalEvents),
        );

        // Then
        self::assertSame($patientId->toString(), $reconstituted->aggregateId());
        self::assertCount(2, $reconstituted->activeTreatments());
        self::assertEmpty($reconstituted->uncommittedEvents());
        self::assertSame(count($historicalEvents), $reconstituted->aggregateVersion());
    }
}
