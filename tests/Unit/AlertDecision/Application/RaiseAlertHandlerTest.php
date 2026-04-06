<?php

declare(strict_types=1);

namespace App\Tests\Unit\AlertDecision\Application;

use App\AlertDecision\Application\Command\RaiseAlert\RaiseAlertCommand;
use App\AlertDecision\Application\Command\RaiseAlert\RaiseAlertHandler;
use App\AlertDecision\Domain\Model\AlertId;
use App\AlertDecision\Domain\Model\AlertStatus;
use App\AlertDecision\Domain\Model\ClinicalAlert;
use App\AlertDecision\Domain\Port\AlertRepositoryInterface;
use App\SharedKernel\Domain\PatientId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RaiseAlertHandlerTest extends TestCase
{
    private InMemoryAlertRepository $alertRepository;
    private RaiseAlertHandler $handler;

    protected function setUp(): void
    {
        $this->alertRepository = new InMemoryAlertRepository();
        $this->handler = new RaiseAlertHandler($this->alertRepository);
    }

    #[Test]
    public function it_raises_and_persists_a_clinical_alert(): void
    {
        // Given
        $patientId = PatientId::generate();
        $command = new RaiseAlertCommand(
            patientId: $patientId->toString(),
            substanceA: 'warfarine',
            substanceB: 'fluconazole',
            severity: 'CI',
            clinicalRisk: 'Hemorragie potentiellement fatale par inhibition du CYP2C9',
        );

        // When
        ($this->handler)($command);

        // Then
        $alerts = $this->alertRepository->all();
        self::assertCount(1, $alerts);

        $alert = \reset($alerts);
        \assert($alert instanceof ClinicalAlert);
        self::assertSame(AlertStatus::PENDING, $alert->status());
    }

    #[Test]
    public function it_creates_alert_with_correct_data(): void
    {
        // Given
        $patientId = PatientId::generate();
        $command = new RaiseAlertCommand(
            patientId: $patientId->toString(),
            substanceA: 'warfarine',
            substanceB: 'fluconazole',
            severity: 'CI',
            clinicalRisk: 'Hemorragie potentiellement fatale par inhibition du CYP2C9',
        );

        // When
        ($this->handler)($command);

        // Then
        $alerts = $this->alertRepository->all();
        $alert = \reset($alerts);
        \assert($alert instanceof ClinicalAlert);

        self::assertSame($patientId->toString(), $alert->patientId()->toString());
        self::assertSame(AlertStatus::PENDING, $alert->status());
    }

    #[Test]
    public function it_handles_ci_severity(): void
    {
        // Given
        $command = new RaiseAlertCommand(
            patientId: PatientId::generate()->toString(),
            substanceA: 'warfarine',
            substanceB: 'fluconazole',
            severity: 'CI',
            clinicalRisk: 'Hemorragie potentiellement fatale par inhibition du CYP2C9',
        );

        // When
        ($this->handler)($command);

        // Then
        $alerts = $this->alertRepository->all();
        self::assertCount(1, $alerts);

        $alert = \reset($alerts);
        \assert($alert instanceof ClinicalAlert);
        self::assertSame(AlertStatus::PENDING, $alert->status());
    }

    #[Test]
    public function it_handles_ad_severity(): void
    {
        // Given
        $command = new RaiseAlertCommand(
            patientId: PatientId::generate()->toString(),
            substanceA: 'warfarine',
            substanceB: 'fluconazole',
            severity: 'AD',
            clinicalRisk: 'Risque hemorragique majore necessitant une surveillance renforcee',
        );

        // When
        ($this->handler)($command);

        // Then
        $alerts = $this->alertRepository->all();
        self::assertCount(1, $alerts);

        $alert = \reset($alerts);
        \assert($alert instanceof ClinicalAlert);
        self::assertSame(AlertStatus::PENDING, $alert->status());
    }
}

// -----------------------------------------------------------------------
// InMemory — stocke les alertes en memoire pour les tests
// -----------------------------------------------------------------------

/**
 * @internal Test double — InMemory repository pour ClinicalAlert
 */
final class InMemoryAlertRepository implements AlertRepositoryInterface
{
    /** @var array<string, ClinicalAlert> */
    private array $alerts = [];

    public function save(ClinicalAlert $alert): void
    {
        $this->alerts[$alert->aggregateId()] = $alert;
    }

    public function ofId(AlertId $alertId): ?ClinicalAlert
    {
        return $this->alerts[$alertId->toString()] ?? null;
    }

    /**
     * @return array<string, ClinicalAlert>
     */
    public function all(): array
    {
        return $this->alerts;
    }
}
