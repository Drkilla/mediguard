<?php

declare(strict_types=1);

namespace App\Tests\Unit\InteractionAnalysis\Domain\Model;

use App\DrugCatalog\Domain\Model\Severity;
use App\InteractionAnalysis\Domain\Model\DetectedInteraction;
use App\InteractionAnalysis\Domain\Model\InteractionReport;
use App\InteractionAnalysis\Domain\Model\MatchType;
use App\SharedKernel\Domain\PatientId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class InteractionReportTest extends TestCase
{
    #[Test]
    public function empty_report_has_no_severity(): void
    {
        $report = new InteractionReport(
            PatientId::generate(),
            new \DateTimeImmutable(),
            [],
        );

        self::assertNull($report->maxSeverity());
        self::assertFalse($report->hasCriticalInteraction());
        self::assertTrue($report->isEmpty());
        self::assertSame(0, $report->count());
    }

    #[Test]
    public function max_severity_returns_ci_when_present(): void
    {
        $report = new InteractionReport(
            PatientId::generate(),
            new \DateTimeImmutable(),
            [
                $this->interaction(Severity::PE),
                $this->interaction(Severity::CI),
                $this->interaction(Severity::APEC),
            ],
        );

        self::assertSame(Severity::CI, $report->maxSeverity());
        self::assertTrue($report->hasCriticalInteraction());
        self::assertSame(3, $report->count());
    }

    #[Test]
    public function max_severity_returns_ad_as_second_highest(): void
    {
        $report = new InteractionReport(
            PatientId::generate(),
            new \DateTimeImmutable(),
            [
                $this->interaction(Severity::PE),
                $this->interaction(Severity::AD),
                $this->interaction(Severity::APEC),
            ],
        );

        self::assertSame(Severity::AD, $report->maxSeverity());
        self::assertTrue($report->hasCriticalInteraction());
    }

    #[Test]
    public function has_critical_interaction_false_for_pe_and_apec(): void
    {
        $report = new InteractionReport(
            PatientId::generate(),
            new \DateTimeImmutable(),
            [
                $this->interaction(Severity::PE),
                $this->interaction(Severity::APEC),
            ],
        );

        self::assertSame(Severity::PE, $report->maxSeverity());
        self::assertFalse($report->hasCriticalInteraction());
        self::assertFalse($report->isEmpty());
        self::assertSame(2, $report->count());
    }

    private function interaction(Severity $severity): DetectedInteraction
    {
        static $counter = 0;
        ++$counter;

        return new DetectedInteraction(
            substanceA: "SUBSTANCE_A_{$counter}",
            substanceB: "SUBSTANCE_B_{$counter}",
            severity: $severity,
            clinicalRisk: 'Risque',
            mechanism: null,
            recommendation: 'Surveillance',
            matchType: MatchType::DIRECT,
        );
    }
}
