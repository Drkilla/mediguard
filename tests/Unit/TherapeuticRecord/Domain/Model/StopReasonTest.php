<?php

declare(strict_types=1);

namespace App\Tests\Unit\TherapeuticRecord\Domain\Model;

use App\TherapeuticRecord\Domain\Model\StopReason;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires pour StopReason — Value Object representant le motif d'arret d'un traitement.
 *
 * Invariants :
 * - Le motif ne peut pas etre vide
 * - Le motif doit contenir au moins 10 caracteres (motif medical minimum)
 */
final class StopReasonTest extends TestCase
{
    #[Test]
    public function it_should_create_stop_reason_when_valid_reason_provided(): void
    {
        // Given
        $reasonText = 'Effet indesirable hepatique severe';

        // When
        $reason = StopReason::fromString($reasonText);

        // Then
        self::assertSame($reasonText, $reason->reason());
    }

    #[Test]
    public function it_should_reject_stop_reason_when_reason_is_empty(): void
    {
        // Then
        $this->expectException(\InvalidArgumentException::class);

        // When
        StopReason::fromString('');
    }

    #[Test]
    public function it_should_reject_stop_reason_when_reason_is_shorter_than_10_characters(): void
    {
        // Then
        $this->expectException(\InvalidArgumentException::class);

        // When — 9 caracteres, en dessous du minimum de 10
        StopReason::fromString('Trop cour');
    }
}
