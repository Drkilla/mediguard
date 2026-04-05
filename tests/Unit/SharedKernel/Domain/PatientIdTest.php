<?php

declare(strict_types=1);

namespace App\Tests\Unit\SharedKernel\Domain;

use App\SharedKernel\Domain\PatientId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires pour PatientId (SharedKernel Value Object).
 *
 * Verifie l'encapsulation d'un UUID v4 identifiant un patient
 * de maniere unique a travers tous les Bounded Contexts.
 */
final class PatientIdTest extends TestCase
{
    #[Test]
    public function it_should_generate_a_valid_uuid_when_calling_generate(): void
    {
        // Given / When
        $patientId = PatientId::generate();

        // Then
        $uuid = $patientId->toString();
        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $uuid,
        );
    }

    #[Test]
    public function it_should_generate_unique_ids_when_calling_generate_twice(): void
    {
        // Given / When
        $first = PatientId::generate();
        $second = PatientId::generate();

        // Then
        self::assertNotSame($first->toString(), $second->toString());
    }

    #[Test]
    public function it_should_create_from_valid_uuid_string_when_calling_from_string(): void
    {
        // Given
        $uuid = '550e8400-e29b-41d4-a716-446655440000';

        // When
        $patientId = PatientId::fromString($uuid);

        // Then
        self::assertSame($uuid, $patientId->toString());
    }

    #[Test]
    public function it_should_return_true_when_comparing_two_identical_patient_ids(): void
    {
        // Given
        $uuid = '550e8400-e29b-41d4-a716-446655440000';
        $first = PatientId::fromString($uuid);
        $second = PatientId::fromString($uuid);

        // When
        $result = $first->equals($second);

        // Then
        self::assertTrue($result);
    }

    #[Test]
    public function it_should_return_false_when_comparing_two_different_patient_ids(): void
    {
        // Given
        $first = PatientId::fromString('550e8400-e29b-41d4-a716-446655440000');
        $second = PatientId::fromString('660e8400-e29b-41d4-a716-446655440000');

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
        PatientId::fromString('not-a-valid-uuid');
    }

    #[Test]
    public function it_should_throw_invalid_argument_exception_when_string_is_empty(): void
    {
        // Then
        $this->expectException(\InvalidArgumentException::class);

        // When
        PatientId::fromString('');
    }
}
