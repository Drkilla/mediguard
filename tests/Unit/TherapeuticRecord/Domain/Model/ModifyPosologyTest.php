<?php

declare(strict_types=1);

namespace App\Tests\Unit\TherapeuticRecord\Domain\Model;

use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\Domain\UserId;
use App\SharedKernel\EventSourcing\EventStream;
use App\Tests\Mother\DrugReferenceMother;
use App\Tests\Mother\PatientTherapeuticRecordMother;
use App\Tests\Mother\PosologyMother;
use App\TherapeuticRecord\Domain\Event\TreatmentModified;
use App\TherapeuticRecord\Domain\Exception\IdenticalPosologyException;
use App\TherapeuticRecord\Domain\Exception\TreatmentAlreadyStoppedException;
use App\TherapeuticRecord\Domain\Exception\TreatmentNotFoundException;
use App\TherapeuticRecord\Domain\Model\ModificationReason;
use App\TherapeuticRecord\Domain\Model\PatientTherapeuticRecord;
use App\TherapeuticRecord\Domain\Model\StopReason;
use App\TherapeuticRecord\Domain\Model\TreatmentId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires pour PatientTherapeuticRecord::modifyPosology().
 *
 * Comportements testes :
 * - Modification nominale de la posologie de Warfarine (5mg -> 7.5mg)
 * - Emission du Domain Event TreatmentModified avec toutes les donnees
 * - Rejet si le traitement n'existe pas dans le bilan
 * - Rejet si le traitement est deja arrete
 * - Rejet si la nouvelle posologie est identique a l'actuelle
 * - Reconstitution depuis EventStream apres modification
 */
final class ModifyPosologyTest extends TestCase
{
    // -----------------------------------------------------------------------
    // Modification nominale — Warfarine 5mg -> 7.5mg (augmentation AVK)
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_update_warfarine_posology_when_dose_is_increased(): void
    {
        // Given — bilan avec Warfarine 5mg/1x/jour/orale
        $fixture = PatientTherapeuticRecordMother::withWarfarineAndParacetamol();
        $record = $fixture->record;
        $warfarineId = $fixture->treatmentIds['warfarine'];
        $newPosology = PosologyMother::warfarineAugmentee(); // 7.5mg, 1x/jour, orale
        $reason = ModificationReason::fromString('Augmentation dose AVK suite INR a 1.4 — cible 2.0-3.0');
        $modifiedBy = UserId::generate();

        // When — augmentation dose AVK suite INR trop bas
        $record->modifyPosology($warfarineId, $newPosology, $reason, $modifiedBy);

        // Then — la posologie active est mise a jour a 7.5mg
        $activeTreatments = $record->activeTreatments();
        $warfarine = null;

        foreach ($activeTreatments as $treatment) {
            if ($treatment->id()->equals($warfarineId)) {
                $warfarine = $treatment;
            }
        }

        self::assertNotNull($warfarine, 'La Warfarine doit toujours etre dans les traitements actifs');
        self::assertTrue($warfarine->posology()->equals($newPosology));
        self::assertSame('7.5mg', $warfarine->posology()->dose());
        self::assertSame('1 fois par jour', $warfarine->posology()->frequency());
        self::assertSame('orale', $warfarine->posology()->route());
    }

    // -----------------------------------------------------------------------
    // Emission du Domain Event TreatmentModified
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_emit_treatment_modified_event_when_posology_is_changed(): void
    {
        // Given
        $patientId = PatientId::generate();
        $fixture = PatientTherapeuticRecordMother::withWarfarineAndParacetamol($patientId);
        $record = $fixture->record;
        $warfarineId = $fixture->treatmentIds['warfarine'];
        $oldPosology = PosologyMother::warfarine();          // 5mg, 1x/jour, orale
        $newPosology = PosologyMother::warfarineAugmentee(); // 7.5mg, 1x/jour, orale
        $reason = ModificationReason::fromString('INR sous-therapeutique a 1.4 — adaptation posologique');
        $modifiedBy = UserId::generate();

        // When
        $record->modifyPosology($warfarineId, $newPosology, $reason, $modifiedBy);

        // Then
        $events = $record->uncommittedEvents();
        self::assertCount(1, $events);

        $event = $events[0];
        self::assertInstanceOf(TreatmentModified::class, $event);
        self::assertTrue($event->patientId()->equals($patientId));
        self::assertTrue($event->treatmentId()->equals($warfarineId));
        self::assertTrue($event->oldPosology()->equals($oldPosology));
        self::assertTrue($event->newPosology()->equals($newPosology));
        self::assertSame('INR sous-therapeutique a 1.4 — adaptation posologique', $event->reason()->reason());
        self::assertTrue($event->modifiedBy()->equals($modifiedBy));
        self::assertSame('treatment_modified', $event->eventName());
        self::assertInstanceOf(\DateTimeImmutable::class, $event->occurredOn());
    }

    // -----------------------------------------------------------------------
    // Rejet — traitement inexistant
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_throw_exception_when_modifying_nonexistent_treatment(): void
    {
        // Given
        $record = PatientTherapeuticRecordMother::empty();
        $unknownId = TreatmentId::generate();
        $newPosology = PosologyMother::warfarineAugmentee();
        $reason = ModificationReason::fromString('Adaptation posologique pour traitement inconnu');
        $modifiedBy = UserId::generate();

        // Then
        $this->expectException(TreatmentNotFoundException::class);

        // When
        $record->modifyPosology($unknownId, $newPosology, $reason, $modifiedBy);
    }

    // -----------------------------------------------------------------------
    // Rejet — traitement deja arrete (on ne modifie pas un traitement inactif)
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_throw_exception_when_modifying_stopped_treatment(): void
    {
        // Given — bilan avec Warfarine arretee
        $fixture = PatientTherapeuticRecordMother::withWarfarineAndParacetamol();
        $record = $fixture->record;
        $warfarineId = $fixture->treatmentIds['warfarine'];
        $stoppedBy = UserId::generate();

        $record->stopTreatment(
            $warfarineId,
            StopReason::fromString('Relais par anticoagulant oral direct'),
            $stoppedBy,
        );
        $record->flushEvents();

        $newPosology = PosologyMother::warfarineAugmentee();
        $reason = ModificationReason::fromString('Tentative modification sur traitement arrete');
        $modifiedBy = UserId::generate();

        // Then
        $this->expectException(TreatmentAlreadyStoppedException::class);

        // When
        $record->modifyPosology($warfarineId, $newPosology, $reason, $modifiedBy);
    }

    // -----------------------------------------------------------------------
    // Rejet — posologie identique (indique un bug appelant)
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_throw_exception_when_new_posology_is_identical(): void
    {
        // Given — bilan avec Warfarine 5mg
        $fixture = PatientTherapeuticRecordMother::withWarfarineAndParacetamol();
        $record = $fixture->record;
        $warfarineId = $fixture->treatmentIds['warfarine'];
        $samePosology = PosologyMother::warfarine(); // 5mg, 1x/jour, orale — identique
        $reason = ModificationReason::fromString('Tentative modification avec posologie identique');
        $modifiedBy = UserId::generate();

        // Then
        $this->expectException(IdenticalPosologyException::class);

        // When
        $record->modifyPosology($warfarineId, $samePosology, $reason, $modifiedBy);
    }

    // -----------------------------------------------------------------------
    // Reconstitution depuis EventStream apres modification
    // -----------------------------------------------------------------------

    #[Test]
    public function it_should_reconstitute_with_updated_posology_from_event_stream(): void
    {
        // Given — creer bilan, ajouter Warfarine 5mg, modifier posologie a 7.5mg
        $patientId = PatientId::generate();
        $record = PatientTherapeuticRecord::create($patientId);

        $warfarineId = TreatmentId::generate();
        $record->addTreatment(
            $warfarineId,
            DrugReferenceMother::warfarine(),
            PosologyMother::warfarine(), // 5mg
        );

        $reason = ModificationReason::fromString('Adaptation posologique suite controle INR');
        $modifiedBy = UserId::generate();
        $record->modifyPosology(
            $warfarineId,
            PosologyMother::warfarineAugmentee(), // 7.5mg
            $reason,
            $modifiedBy,
        );

        $historicalEvents = $record->uncommittedEvents();

        // When — reconstitution depuis l'EventStream
        $reconstituted = PatientTherapeuticRecord::reconstituteFrom(
            new EventStream($historicalEvents),
        );

        // Then
        self::assertSame($patientId->toString(), $reconstituted->aggregateId());

        $activeTreatments = $reconstituted->activeTreatments();
        self::assertCount(1, $activeTreatments);

        $warfarine = $activeTreatments[0];
        self::assertTrue($warfarine->id()->equals($warfarineId));
        self::assertSame('7.5mg', $warfarine->posology()->dose());
        self::assertSame('1 fois par jour', $warfarine->posology()->frequency());
        self::assertSame('orale', $warfarine->posology()->route());

        self::assertEmpty($reconstituted->uncommittedEvents());
        self::assertSame(count($historicalEvents), $reconstituted->aggregateVersion());
    }
}
