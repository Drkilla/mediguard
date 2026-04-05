<?php

declare(strict_types=1);

namespace App\Tests\Unit\SharedKernel\EventSourcing;

use App\SharedKernel\EventSourcing\EventStream;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires pour EventStream (SharedKernel EventSourcing).
 *
 * Verifie qu'un EventStream est un conteneur iterable et comptable
 * de DomainEvents, utilise pour la reconstitution d'Aggregates.
 */
final class EventStreamTest extends TestCase
{
    #[Test]
    public function it_should_create_stream_from_array_of_events(): void
    {
        // Given
        $events = [
            new FakeEvent('first'),
            new FakeEvent('second'),
        ];

        // When
        $stream = new EventStream($events);

        // Then
        $collected = [];
        foreach ($stream as $event) {
            $collected[] = $event;
        }

        self::assertCount(2, $collected);
        self::assertSame('first', $collected[0]->payload());
        self::assertSame('second', $collected[1]->payload());
    }

    #[Test]
    public function it_should_iterate_without_error_when_stream_is_empty(): void
    {
        // Given / When
        $stream = new EventStream([]);

        // Then
        $collected = [];
        foreach ($stream as $event) {
            $collected[] = $event;
        }

        self::assertEmpty($collected);
    }

    #[Test]
    public function it_should_return_event_count_when_counted(): void
    {
        // Given
        $stream = new EventStream([
            new FakeEvent('a'),
            new FakeEvent('b'),
            new FakeEvent('c'),
        ]);

        // When
        $count = count($stream);

        // Then
        self::assertSame(3, $count);
    }

    #[Test]
    public function it_should_return_zero_count_when_stream_is_empty(): void
    {
        // Given / When
        $stream = new EventStream([]);

        // Then
        self::assertSame(0, count($stream));
    }
}
