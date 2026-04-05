<?php

declare(strict_types=1);

namespace App\Tests\Unit\SharedKernel\Domain;

use App\SharedKernel\Domain\CISCode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires pour CISCode (SharedKernel Value Object).
 *
 * Le Code CIS (Code Identifiant de Specialite) est l'identifiant unique
 * attribue par la BDPM/ANSM a chaque specialite pharmaceutique francaise.
 * C'est un code de exactement 8 chiffres.
 */
final class CISCodeTest extends TestCase
{
    #[Test]
    public function it_should_create_from_valid_eight_digit_string_when_calling_from_string(): void
    {
        // Given
        $code = '60001234';

        // When
        $cisCode = CISCode::fromString($code);

        // Then
        self::assertSame('60001234', $cisCode->toString());
    }

    #[Test]
    public function it_should_return_true_when_comparing_two_identical_cis_codes(): void
    {
        // Given
        $first = CISCode::fromString('60001234');
        $second = CISCode::fromString('60001234');

        // When
        $result = $first->equals($second);

        // Then
        self::assertTrue($result);
    }

    #[Test]
    public function it_should_return_false_when_comparing_two_different_cis_codes(): void
    {
        // Given
        $first = CISCode::fromString('60001234');
        $second = CISCode::fromString('67890123');

        // When
        $result = $first->equals($second);

        // Then
        self::assertFalse($result);
    }

    #[Test]
    public function it_should_throw_invalid_argument_exception_when_code_is_empty(): void
    {
        // Then
        $this->expectException(\InvalidArgumentException::class);

        // When
        CISCode::fromString('');
    }

    #[Test]
    public function it_should_throw_invalid_argument_exception_when_code_has_fewer_than_eight_digits(): void
    {
        // Then
        $this->expectException(\InvalidArgumentException::class);

        // When
        CISCode::fromString('1234567');
    }

    #[Test]
    public function it_should_throw_invalid_argument_exception_when_code_has_more_than_eight_digits(): void
    {
        // Then
        $this->expectException(\InvalidArgumentException::class);

        // When
        CISCode::fromString('123456789');
    }

    #[Test]
    public function it_should_throw_invalid_argument_exception_when_code_contains_letters(): void
    {
        // Then
        $this->expectException(\InvalidArgumentException::class);

        // When
        CISCode::fromString('6000AB34');
    }

    #[Test]
    public function it_should_throw_invalid_argument_exception_when_code_contains_special_characters(): void
    {
        // Then
        $this->expectException(\InvalidArgumentException::class);

        // When
        CISCode::fromString('6000-234');
    }
}
