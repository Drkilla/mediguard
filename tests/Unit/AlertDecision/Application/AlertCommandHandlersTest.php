<?php

declare(strict_types=1);

namespace App\Tests\Unit\AlertDecision\Application;

use App\AlertDecision\Application\Command\AcknowledgeAlert\AcknowledgeAlertCommand;
use App\AlertDecision\Application\Command\AcknowledgeAlert\AcknowledgeAlertHandler;
use App\AlertDecision\Application\Command\OverrideAlert\OverrideAlertCommand;
use App\AlertDecision\Application\Command\OverrideAlert\OverrideAlertHandler;
use App\AlertDecision\Application\Command\ResolveAlert\ResolveAlertCommand;
use App\AlertDecision\Application\Command\ResolveAlert\ResolveAlertHandler;
use App\AlertDecision\Domain\Exception\InsufficientJustificationException;
use App\AlertDecision\Domain\Exception\InvalidAlertTransitionException;
use App\AlertDecision\Domain\Model\AlertId;
use App\AlertDecision\Domain\Model\AlertStatus;
use App\AlertDecision\Domain\Model\ClinicalAlert;
use App\DrugCatalog\Domain\Model\Severity;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\Domain\UserId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires pour les handlers CQRS des alertes cliniques :
 * AcknowledgeAlertHandler, OverrideAlertHandler, ResolveAlertHandler.
 */
final class AlertCommandHandlersTest extends TestCase
{
    private const string VALID_JUSTIFICATION = 'Le rapport benefice/risque a ete evalue par le pharmacien clinicien et le prescripteur. '
        . 'Surveillance INR bi-hebdomadaire pendant toute la duree du traitement.';

    private InMemoryAlertRepository $alertRepository;

    protected function setUp(): void
    {
        $this->alertRepository = new InMemoryAlertRepository();
    }

    // -----------------------------------------------------------------------
    // AcknowledgeAlertHandler
    // -----------------------------------------------------------------------

    #[Test]
    public function it_acknowledges_a_pending_alert(): void
    {
        $alertId = AlertId::generate();
        $this->seedAlert($alertId);

        $handler = new AcknowledgeAlertHandler($this->alertRepository);
        $handler(new AcknowledgeAlertCommand(
            alertId: $alertId->toString(),
            userId: UserId::generate()->toString(),
        ));

        $alert = $this->alertRepository->ofId($alertId);
        self::assertNotNull($alert);
        self::assertSame(AlertStatus::ACKNOWLEDGED, $alert->status());
    }

    #[Test]
    public function it_throws_when_acknowledging_non_pending_alert(): void
    {
        $alertId = AlertId::generate();
        $this->seedAlert($alertId);

        $handler = new AcknowledgeAlertHandler($this->alertRepository);
        $handler(new AcknowledgeAlertCommand(
            alertId: $alertId->toString(),
            userId: UserId::generate()->toString(),
        ));

        self::expectException(InvalidAlertTransitionException::class);

        $handler(new AcknowledgeAlertCommand(
            alertId: $alertId->toString(),
            userId: UserId::generate()->toString(),
        ));
    }

    #[Test]
    public function it_throws_when_acknowledging_unknown_alert(): void
    {
        $handler = new AcknowledgeAlertHandler($this->alertRepository);

        self::expectException(\RuntimeException::class);

        $handler(new AcknowledgeAlertCommand(
            alertId: AlertId::generate()->toString(),
            userId: UserId::generate()->toString(),
        ));
    }

    // -----------------------------------------------------------------------
    // OverrideAlertHandler
    // -----------------------------------------------------------------------

    #[Test]
    public function it_overrides_a_pending_alert_with_valid_justification(): void
    {
        $alertId = AlertId::generate();
        $this->seedAlert($alertId);

        $handler = new OverrideAlertHandler($this->alertRepository);
        $handler(new OverrideAlertCommand(
            alertId: $alertId->toString(),
            userId: UserId::generate()->toString(),
            justification: self::VALID_JUSTIFICATION,
        ));

        $alert = $this->alertRepository->ofId($alertId);
        self::assertNotNull($alert);
        self::assertSame(AlertStatus::OVERRIDDEN, $alert->status());
    }

    #[Test]
    public function it_throws_when_justification_is_too_short(): void
    {
        $alertId = AlertId::generate();
        $this->seedAlert($alertId);

        $handler = new OverrideAlertHandler($this->alertRepository);

        self::expectException(InsufficientJustificationException::class);

        $handler(new OverrideAlertCommand(
            alertId: $alertId->toString(),
            userId: UserId::generate()->toString(),
            justification: 'Trop court.',
        ));
    }

    #[Test]
    public function it_throws_when_overriding_resolved_alert(): void
    {
        $alertId = AlertId::generate();
        $this->seedAlert($alertId);

        // Resolve first
        $alert = $this->alertRepository->ofId($alertId);
        \assert($alert instanceof ClinicalAlert);
        $alert->resolve(UserId::generate());
        $this->alertRepository->save($alert);

        $handler = new OverrideAlertHandler($this->alertRepository);

        self::expectException(InvalidAlertTransitionException::class);

        $handler(new OverrideAlertCommand(
            alertId: $alertId->toString(),
            userId: UserId::generate()->toString(),
            justification: self::VALID_JUSTIFICATION,
        ));
    }

    #[Test]
    public function it_throws_when_overriding_unknown_alert(): void
    {
        $handler = new OverrideAlertHandler($this->alertRepository);

        self::expectException(\RuntimeException::class);

        $handler(new OverrideAlertCommand(
            alertId: AlertId::generate()->toString(),
            userId: UserId::generate()->toString(),
            justification: self::VALID_JUSTIFICATION,
        ));
    }

    // -----------------------------------------------------------------------
    // ResolveAlertHandler
    // -----------------------------------------------------------------------

    #[Test]
    public function it_resolves_a_pending_alert(): void
    {
        $alertId = AlertId::generate();
        $this->seedAlert($alertId);

        $handler = new ResolveAlertHandler($this->alertRepository);
        $handler(new ResolveAlertCommand(
            alertId: $alertId->toString(),
            userId: UserId::generate()->toString(),
        ));

        $alert = $this->alertRepository->ofId($alertId);
        self::assertNotNull($alert);
        self::assertSame(AlertStatus::RESOLVED, $alert->status());
    }

    #[Test]
    public function it_resolves_an_acknowledged_alert(): void
    {
        $alertId = AlertId::generate();
        $this->seedAlert($alertId);

        $alert = $this->alertRepository->ofId($alertId);
        \assert($alert instanceof ClinicalAlert);
        $alert->acknowledge(UserId::generate());
        $this->alertRepository->save($alert);

        $handler = new ResolveAlertHandler($this->alertRepository);
        $handler(new ResolveAlertCommand(
            alertId: $alertId->toString(),
            userId: UserId::generate()->toString(),
        ));

        $reloaded = $this->alertRepository->ofId($alertId);
        self::assertNotNull($reloaded);
        self::assertSame(AlertStatus::RESOLVED, $reloaded->status());
    }

    #[Test]
    public function it_throws_when_resolving_already_resolved_alert(): void
    {
        $alertId = AlertId::generate();
        $this->seedAlert($alertId);

        $handler = new ResolveAlertHandler($this->alertRepository);
        $handler(new ResolveAlertCommand(
            alertId: $alertId->toString(),
            userId: UserId::generate()->toString(),
        ));

        self::expectException(\App\AlertDecision\Domain\Exception\AlertAlreadyResolvedException::class);

        $handler(new ResolveAlertCommand(
            alertId: $alertId->toString(),
            userId: UserId::generate()->toString(),
        ));
    }

    #[Test]
    public function it_throws_when_resolving_unknown_alert(): void
    {
        $handler = new ResolveAlertHandler($this->alertRepository);

        self::expectException(\RuntimeException::class);

        $handler(new ResolveAlertCommand(
            alertId: AlertId::generate()->toString(),
            userId: UserId::generate()->toString(),
        ));
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function seedAlert(AlertId $alertId): void
    {
        $alert = ClinicalAlert::raise(
            $alertId,
            PatientId::generate(),
            'warfarine',
            'fluconazole',
            Severity::CI,
            'Hemorragie potentiellement fatale par inhibition du CYP2C9',
        );

        $this->alertRepository->save($alert);
    }
}
