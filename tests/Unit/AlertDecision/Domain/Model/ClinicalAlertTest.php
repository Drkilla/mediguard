<?php

declare(strict_types=1);

namespace App\Tests\Unit\AlertDecision\Domain\Model;

use App\AlertDecision\Domain\Event\AlertAcknowledged;
use App\AlertDecision\Domain\Event\AlertOverridden;
use App\AlertDecision\Domain\Event\AlertRaised;
use App\AlertDecision\Domain\Event\AlertResolved;
use App\AlertDecision\Domain\Exception\AlertAlreadyResolvedException;
use App\AlertDecision\Domain\Exception\InsufficientJustificationException;
use App\AlertDecision\Domain\Exception\InvalidAlertTransitionException;
use App\AlertDecision\Domain\Model\AlertId;
use App\AlertDecision\Domain\Model\AlertStatus;
use App\AlertDecision\Domain\Model\ClinicalAlert;
use App\AlertDecision\Domain\Model\Justification;
use App\DrugCatalog\Domain\Model\Severity;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\Domain\UserId;
use App\SharedKernel\EventSourcing\EventStream;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires pour ClinicalAlert — Aggregate Root du Alert & Decision BC.
 *
 * Verifie le cycle de vie complet d'une alerte clinique :
 * raise (PENDING) -> acknowledge -> override -> resolve,
 * avec les gardes de transition et la validation de justification.
 */
final class ClinicalAlertTest extends TestCase
{
    private const string VALID_JUSTIFICATION = 'Le rapport benefice/risque a ete evalue par le pharmacien clinicien et le prescripteur. '
        . 'Le patient sera suivi par INR bi-hebdomadaire pendant toute la duree du traitement.';

    // -----------------------------------------------------------------------
    // raise() — creation d'une alerte
    // -----------------------------------------------------------------------

    #[Test]
    public function it_raises_alert_with_pending_status(): void
    {
        $alert = $this->raiseAlert();

        self::assertSame(AlertStatus::PENDING, $alert->status());

        $events = $alert->uncommittedEvents();
        self::assertCount(1, $events);

        $raised = $this->findEvent($events, AlertRaised::class);
        self::assertNotNull($raised);
        self::assertSame('warfarine', $raised->substanceA());
        self::assertSame('fluconazole', $raised->substanceB());
        self::assertSame(Severity::CI, $raised->severity());
        self::assertSame('Hemorragie potentiellement fatale par inhibition du CYP2C9', $raised->clinicalRisk());
        self::assertSame('alert_raised', $raised->eventName());
    }

    // -----------------------------------------------------------------------
    // acknowledge() — prise en compte par un professionnel de sante
    // -----------------------------------------------------------------------

    #[Test]
    public function it_acknowledges_pending_alert(): void
    {
        $alert = $this->raiseAlert();
        $alert->flushEvents();

        $userId = UserId::generate();
        $alert->acknowledge($userId);

        self::assertSame(AlertStatus::ACKNOWLEDGED, $alert->status());

        $events = $alert->uncommittedEvents();
        self::assertCount(1, $events);

        $acknowledged = $this->findEvent($events, AlertAcknowledged::class);
        self::assertNotNull($acknowledged);
        self::assertSame($userId->toString(), $acknowledged->acknowledgedBy()->toString());
        self::assertSame('alert_acknowledged', $acknowledged->eventName());
    }

    #[Test]
    public function it_throws_when_acknowledging_already_acknowledged_alert(): void
    {
        $alert = $this->raiseAlert();
        $alert->acknowledge(UserId::generate());

        self::expectException(InvalidAlertTransitionException::class);

        $alert->acknowledge(UserId::generate());
    }

    #[Test]
    public function it_throws_when_acknowledging_overridden_alert(): void
    {
        $alert = $this->raiseAlert();
        $justification = Justification::fromString(self::VALID_JUSTIFICATION);
        $alert->override(UserId::generate(), $justification);

        self::expectException(InvalidAlertTransitionException::class);

        $alert->acknowledge(UserId::generate());
    }

    #[Test]
    public function it_throws_when_acknowledging_resolved_alert(): void
    {
        $alert = $this->raiseAlert();
        $alert->resolve(UserId::generate());

        self::expectException(InvalidAlertTransitionException::class);

        $alert->acknowledge(UserId::generate());
    }

    // -----------------------------------------------------------------------
    // override() — surcharge avec justification clinique
    // -----------------------------------------------------------------------

    #[Test]
    public function it_overrides_pending_alert_with_valid_justification(): void
    {
        $alert = $this->raiseAlert();
        $alert->flushEvents();

        $userId = UserId::generate();
        $justification = Justification::fromString(self::VALID_JUSTIFICATION);

        $alert->override($userId, $justification);

        self::assertSame(AlertStatus::OVERRIDDEN, $alert->status());

        $events = $alert->uncommittedEvents();
        self::assertCount(1, $events);

        $overridden = $this->findEvent($events, AlertOverridden::class);
        self::assertNotNull($overridden);
        self::assertSame($userId->toString(), $overridden->overriddenBy()->toString());
        self::assertSame(self::VALID_JUSTIFICATION, $overridden->justification());
        self::assertSame('alert_overridden', $overridden->eventName());
    }

    #[Test]
    public function it_overrides_acknowledged_alert(): void
    {
        $alert = $this->raiseAlert();
        $alert->acknowledge(UserId::generate());
        $alert->flushEvents();

        $userId = UserId::generate();
        $justification = Justification::fromString(self::VALID_JUSTIFICATION);

        $alert->override($userId, $justification);

        self::assertSame(AlertStatus::OVERRIDDEN, $alert->status());

        $overridden = $this->findEvent($alert->uncommittedEvents(), AlertOverridden::class);
        self::assertNotNull($overridden);
    }

    #[Test]
    public function it_throws_when_justification_is_too_short(): void
    {
        self::expectException(InsufficientJustificationException::class);

        Justification::fromString('Justification trop courte.');
    }

    #[Test]
    public function it_throws_when_overriding_already_overridden_alert(): void
    {
        $alert = $this->raiseAlert();
        $justification = Justification::fromString(self::VALID_JUSTIFICATION);
        $alert->override(UserId::generate(), $justification);

        self::expectException(InvalidAlertTransitionException::class);

        $alert->override(UserId::generate(), $justification);
    }

    #[Test]
    public function it_throws_when_overriding_resolved_alert(): void
    {
        $alert = $this->raiseAlert();
        $alert->resolve(UserId::generate());

        self::expectException(InvalidAlertTransitionException::class);

        $justification = Justification::fromString(self::VALID_JUSTIFICATION);
        $alert->override(UserId::generate(), $justification);
    }

    // -----------------------------------------------------------------------
    // resolve() — resolution de l'alerte
    // -----------------------------------------------------------------------

    #[Test]
    public function it_resolves_pending_alert(): void
    {
        $alert = $this->raiseAlert();
        $alert->flushEvents();

        $userId = UserId::generate();
        $alert->resolve($userId);

        self::assertSame(AlertStatus::RESOLVED, $alert->status());

        $events = $alert->uncommittedEvents();
        self::assertCount(1, $events);

        $resolved = $this->findEvent($events, AlertResolved::class);
        self::assertNotNull($resolved);
        self::assertSame($userId->toString(), $resolved->resolvedBy()->toString());
        self::assertSame('alert_resolved', $resolved->eventName());
    }

    #[Test]
    public function it_resolves_acknowledged_alert(): void
    {
        $alert = $this->raiseAlert();
        $alert->acknowledge(UserId::generate());
        $alert->flushEvents();

        $alert->resolve(UserId::generate());

        self::assertSame(AlertStatus::RESOLVED, $alert->status());

        $resolved = $this->findEvent($alert->uncommittedEvents(), AlertResolved::class);
        self::assertNotNull($resolved);
    }

    #[Test]
    public function it_resolves_overridden_alert(): void
    {
        $alert = $this->raiseAlert();
        $justification = Justification::fromString(self::VALID_JUSTIFICATION);
        $alert->override(UserId::generate(), $justification);
        $alert->flushEvents();

        $alert->resolve(UserId::generate());

        self::assertSame(AlertStatus::RESOLVED, $alert->status());

        $resolved = $this->findEvent($alert->uncommittedEvents(), AlertResolved::class);
        self::assertNotNull($resolved);
    }

    #[Test]
    public function it_throws_when_resolving_already_resolved_alert(): void
    {
        $alert = $this->raiseAlert();
        $alert->resolve(UserId::generate());

        self::expectException(AlertAlreadyResolvedException::class);

        $alert->resolve(UserId::generate());
    }

    // -----------------------------------------------------------------------
    // Reconstitution depuis EventStream
    // -----------------------------------------------------------------------

    #[Test]
    public function it_reconstitutes_from_event_stream(): void
    {
        $alertId = AlertId::generate();
        $patientId = PatientId::generate();

        $alert = ClinicalAlert::raise(
            $alertId,
            $patientId,
            'warfarine',
            'fluconazole',
            Severity::CI,
            'Hemorragie potentiellement fatale par inhibition du CYP2C9',
        );
        $alert->acknowledge(UserId::generate());
        $justification = Justification::fromString(self::VALID_JUSTIFICATION);
        $alert->override(UserId::generate(), $justification);
        $alert->resolve(UserId::generate());

        $historicalEvents = $alert->uncommittedEvents();

        $reconstituted = ClinicalAlert::reconstituteFrom(
            new EventStream($historicalEvents),
        );

        self::assertSame($alertId->toString(), $reconstituted->aggregateId());
        self::assertSame($patientId->toString(), $reconstituted->patientId()->toString());
        self::assertSame(AlertStatus::RESOLVED, $reconstituted->status());
        self::assertEmpty($reconstituted->uncommittedEvents());
        self::assertSame(\count($historicalEvents), $reconstituted->aggregateVersion());
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function raiseAlert(?AlertId $alertId = null, ?PatientId $patientId = null): ClinicalAlert
    {
        return ClinicalAlert::raise(
            $alertId ?? AlertId::generate(),
            $patientId ?? PatientId::generate(),
            'warfarine',
            'fluconazole',
            Severity::CI,
            'Hemorragie potentiellement fatale par inhibition du CYP2C9',
        );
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
