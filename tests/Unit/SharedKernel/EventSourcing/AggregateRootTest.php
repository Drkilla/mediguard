<?php

declare(strict_types=1);

namespace App\Tests\Unit\SharedKernel\EventSourcing;

use App\SharedKernel\EventSourcing\EventStream;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires pour AggregateRoot (SharedKernel EventSourcing).
 *
 * Verifie le cycle de vie d'un Aggregate Event Sourced :
 * enregistrement d'events, reconstitution, gestion de version, flush.
 */
final class AggregateRootTest extends TestCase
{
    #[Test]
    public function it_should_have_version_zero_and_no_uncommitted_events_when_freshly_created(): void
    {
        // Given / When
        $aggregate = new FakeAggregate();

        // Then
        self::assertSame(0, $aggregate->aggregateVersion());
        self::assertEmpty($aggregate->uncommittedEvents());
    }

    #[Test]
    public function it_should_record_event_and_apply_state_change_when_recording(): void
    {
        // Given
        $payload = 'treatment-added';

        // When
        $aggregate = FakeAggregate::createWith($payload);

        // Then
        self::assertSame($payload, $aggregate->lastPayload());
    }

    #[Test]
    public function it_should_return_uncommitted_events_when_events_have_been_recorded(): void
    {
        // Given / When
        $aggregate = FakeAggregate::createWith('first');
        $aggregate->doSomething('second');

        // Then
        $events = $aggregate->uncommittedEvents();
        self::assertCount(2, $events);
        self::assertInstanceOf(FakeEvent::class, $events[0]);
        self::assertInstanceOf(FakeEvent::class, $events[1]);
        self::assertSame('first', $events[0]->payload());
        self::assertSame('second', $events[1]->payload());
    }

    #[Test]
    public function it_should_clear_uncommitted_events_when_flushed(): void
    {
        // Given
        $aggregate = FakeAggregate::createWith('something');
        self::assertNotEmpty($aggregate->uncommittedEvents());

        // When
        $aggregate->flushEvents();

        // Then
        self::assertEmpty($aggregate->uncommittedEvents());
    }

    #[Test]
    public function it_should_reconstitute_aggregate_from_event_stream(): void
    {
        // Given
        $events = new EventStream([
            new FakeEvent('first'),
            new FakeEvent('second'),
            new FakeEvent('third'),
        ]);

        // When
        $aggregate = FakeAggregate::reconstituteFrom($events);

        // Then
        self::assertSame('third', $aggregate->lastPayload());
    }

    #[Test]
    public function it_should_increment_version_for_each_event_when_reconstituting(): void
    {
        // Given
        $events = new EventStream([
            new FakeEvent('one'),
            new FakeEvent('two'),
            new FakeEvent('three'),
        ]);

        // When
        $aggregate = FakeAggregate::reconstituteFrom($events);

        // Then
        self::assertSame(3, $aggregate->aggregateVersion());
    }

    #[Test]
    public function it_should_have_no_uncommitted_events_when_reconstituted_from_stream(): void
    {
        // Given
        $events = new EventStream([
            new FakeEvent('replayed'),
        ]);

        // When
        $aggregate = FakeAggregate::reconstituteFrom($events);

        // Then
        self::assertEmpty($aggregate->uncommittedEvents());
    }

    #[Test]
    public function it_should_track_new_events_separately_when_recording_after_reconstitution(): void
    {
        // Given
        $historicalEvents = new EventStream([
            new FakeEvent('historical-1'),
            new FakeEvent('historical-2'),
        ]);
        $aggregate = FakeAggregate::reconstituteFrom($historicalEvents);

        // When
        $aggregate->doSomething('new-command');

        // Then
        $uncommitted = $aggregate->uncommittedEvents();
        self::assertCount(1, $uncommitted);
        self::assertSame('new-command', $uncommitted[0]->payload());
        self::assertSame('new-command', $aggregate->lastPayload());
    }
}
