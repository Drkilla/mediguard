<?php

declare(strict_types=1);

namespace App\Tests\Unit\SharedKernel\Domain;

use App\SharedKernel\Domain\ActiveSubstance;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires pour ActiveSubstance (SharedKernel Value Object).
 *
 * Represente une substance active (DCI — denomination commune internationale).
 * Utilise a travers les Bounded Contexts TherapeuticRecord, InteractionAnalysis
 * et AlertDecision pour identifier les principes actifs des medicaments.
 */
final class ActiveSubstanceTest extends TestCase
{
    #[Test]
    public function it_should_create_from_valid_name_when_calling_from_string(): void
    {
        // Given
        $name = 'Warfarine';

        // When
        $substance = ActiveSubstance::fromString($name);

        // Then
        self::assertSame('Warfarine', $substance->name());
    }

    #[Test]
    public function it_should_preserve_substance_name_for_known_dci(): void
    {
        // Given / When
        $fluconazole = ActiveSubstance::fromString('Fluconazole');
        $paracetamol = ActiveSubstance::fromString('Paracetamol');
        $metformine = ActiveSubstance::fromString('Metformine');
        $amiodarone = ActiveSubstance::fromString('Amiodarone');

        // Then
        self::assertSame('Fluconazole', $fluconazole->name());
        self::assertSame('Paracetamol', $paracetamol->name());
        self::assertSame('Metformine', $metformine->name());
        self::assertSame('Amiodarone', $amiodarone->name());
    }

    #[Test]
    public function it_should_return_true_when_comparing_two_identical_substances(): void
    {
        // Given
        $first = ActiveSubstance::fromString('Warfarine');
        $second = ActiveSubstance::fromString('Warfarine');

        // When
        $result = $first->equals($second);

        // Then
        self::assertTrue($result);
    }

    #[Test]
    public function it_should_return_true_when_comparing_substances_with_different_casing(): void
    {
        // Given — la comparaison est case-insensitive (DCI normalise)
        $lowercase = ActiveSubstance::fromString('warfarine');
        $uppercase = ActiveSubstance::fromString('WARFARINE');
        $mixedCase = ActiveSubstance::fromString('Warfarine');

        // When / Then
        self::assertTrue($lowercase->equals($uppercase));
        self::assertTrue($uppercase->equals($mixedCase));
        self::assertTrue($mixedCase->equals($lowercase));
    }

    #[Test]
    public function it_should_return_false_when_comparing_two_different_substances(): void
    {
        // Given
        $warfarine = ActiveSubstance::fromString('Warfarine');
        $fluconazole = ActiveSubstance::fromString('Fluconazole');

        // When
        $result = $warfarine->equals($fluconazole);

        // Then
        self::assertFalse($result);
    }

    #[Test]
    public function it_should_throw_invalid_argument_exception_when_name_is_empty(): void
    {
        // Then
        $this->expectException(\InvalidArgumentException::class);

        // When
        ActiveSubstance::fromString('');
    }

    #[Test]
    public function it_should_throw_invalid_argument_exception_when_name_is_only_whitespace(): void
    {
        // Then
        $this->expectException(\InvalidArgumentException::class);

        // When
        ActiveSubstance::fromString('   ');
    }
}
