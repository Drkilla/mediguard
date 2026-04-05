<?php

declare(strict_types=1);

namespace App\Tests\Unit\SharedKernel\Domain;

use App\SharedKernel\Domain\DrugId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires pour DrugId (SharedKernel Value Object).
 *
 * Verifie l'encapsulation d'un UUID v4 identifiant un medicament
 * de maniere unique a travers tous les Bounded Contexts.
 */
final class DrugIdTest extends TestCase
{
    #[Test]
    public function it_should_generate_a_valid_uuid_when_calling_generate(): void
    {
        // Given / When
        $drugId = DrugId::generate();

        // Then
        $uuid = $drugId->toString();
        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $uuid,
        );
    }

    #[Test]
    public function it_should_generate_unique_ids_when_calling_generate_twice(): void
    {
        // Given / When
        $first = DrugId::generate();
        $second = DrugId::generate();

        // Then
        self::assertNotSame($first->toString(), $second->toString());
    }

    #[Test]
    public function it_should_create_from_valid_uuid_string_when_calling_from_string(): void
    {
        // Given
        $uuid = 'a1b2c3d4-e5f6-4a7b-8c9d-0e1f2a3b4c5d';

        // When
        $drugId = DrugId::fromString($uuid);

        // Then
        self::assertSame($uuid, $drugId->toString());
    }

    #[Test]
    public function it_should_return_true_when_comparing_two_identical_drug_ids(): void
    {
        // Given
        $uuid = 'a1b2c3d4-e5f6-4a7b-8c9d-0e1f2a3b4c5d';
        $first = DrugId::fromString($uuid);
        $second = DrugId::fromString($uuid);

        // When
        $result = $first->equals($second);

        // Then
        self::assertTrue($result);
    }

    #[Test]
    public function it_should_return_false_when_comparing_two_different_drug_ids(): void
    {
        // Given
        $first = DrugId::fromString('a1b2c3d4-e5f6-4a7b-8c9d-0e1f2a3b4c5d');
        $second = DrugId::fromString('b2c3d4e5-f6a7-4b8c-9d0e-1f2a3b4c5d6e');

        // When
        $result = $first->equals($second);

        // Then
        self::assertFalse($result);
    }

    #[Test]
    public function it_should_throw_invalid_argument_exception_when_string_is_not_a_uuid(): void
    {
        // Then
        $this->expectException(\InvalidArgumentException::class);

        // When
        DrugId::fromString('not-a-valid-uuid');
    }

    #[Test]
    public function it_should_throw_invalid_argument_exception_when_string_is_empty(): void
    {
        // Then
        $this->expectException(\InvalidArgumentException::class);

        // When
        DrugId::fromString('');
    }
}
