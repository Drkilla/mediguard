<?php

declare(strict_types=1);

namespace App\Tests\Unit\InteractionAnalysis\Domain\Model;

use App\DrugCatalog\Domain\Model\Severity;
use App\InteractionAnalysis\Domain\Model\DetectedInteraction;
use App\InteractionAnalysis\Domain\Model\MatchType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DetectedInteractionTest extends TestCase
{
    #[Test]
    public function it_constructs_a_direct_interaction(): void
    {
        $interaction = new DetectedInteraction(
            substanceA: 'FLUCONAZOLE',
            substanceB: 'ABROCITINIB',
            severity: Severity::PE,
            clinicalRisk: 'Risque de majoration des effets indesirables',
            mechanism: 'Inhibition enzymatique CYP',
            recommendation: 'Surveillance clinique',
            matchType: MatchType::DIRECT,
        );

        self::assertSame('FLUCONAZOLE', $interaction->substanceA);
        self::assertSame('ABROCITINIB', $interaction->substanceB);
        self::assertSame(Severity::PE, $interaction->severity);
        self::assertSame(MatchType::DIRECT, $interaction->matchType);
        self::assertNull($interaction->classNameA);
        self::assertNull($interaction->classNameB);
    }

    #[Test]
    public function it_constructs_an_interaction_via_class(): void
    {
        $interaction = new DetectedInteraction(
            substanceA: 'WARFARINE',
            substanceB: 'FLUCONAZOLE',
            severity: Severity::PE,
            clinicalRisk: 'Augmentation de l\'effet anticoagulant',
            mechanism: null,
            recommendation: 'Controle INR renforce',
            matchType: MatchType::VIA_CLASS_A,
            classNameA: 'ANTIVITAMINES K',
        );

        self::assertSame(MatchType::VIA_CLASS_A, $interaction->matchType);
        self::assertSame('ANTIVITAMINES K', $interaction->classNameA);
        self::assertNull($interaction->classNameB);
    }

    #[Test]
    public function deduplication_key_is_symmetric(): void
    {
        $ab = new DetectedInteraction(
            substanceA: 'FLUCONAZOLE',
            substanceB: 'WARFARINE',
            severity: Severity::PE,
            clinicalRisk: 'Risque',
            mechanism: null,
            recommendation: 'Surveillance',
            matchType: MatchType::DIRECT,
        );

        $ba = new DetectedInteraction(
            substanceA: 'WARFARINE',
            substanceB: 'FLUCONAZOLE',
            severity: Severity::PE,
            clinicalRisk: 'Risque',
            mechanism: null,
            recommendation: 'Surveillance',
            matchType: MatchType::VIA_CLASS_A,
            classNameA: 'ANTIVITAMINES K',
        );

        self::assertSame($ab->deduplicationKey(), $ba->deduplicationKey());
    }

    #[Test]
    public function deduplication_key_differs_by_severity(): void
    {
        $pe = new DetectedInteraction(
            substanceA: 'WARFARINE',
            substanceB: 'FLUCONAZOLE',
            severity: Severity::PE,
            clinicalRisk: 'Risque',
            mechanism: null,
            recommendation: 'Surveillance',
            matchType: MatchType::DIRECT,
        );

        $ci = new DetectedInteraction(
            substanceA: 'WARFARINE',
            substanceB: 'FLUCONAZOLE',
            severity: Severity::CI,
            clinicalRisk: 'Risque grave',
            mechanism: null,
            recommendation: 'Contre-indication',
            matchType: MatchType::DIRECT,
        );

        self::assertNotSame($pe->deduplicationKey(), $ci->deduplicationKey());
    }
}
