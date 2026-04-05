<?php

declare(strict_types=1);

namespace App\SharedKernel\EventSourcing;

/**
 * Conteneur ordonne et immutable de DomainEvents.
 *
 * Utilise pour la reconstitution d'un Aggregate depuis l'Event Store.
 * Iterable et comptable pour un parcours naturel dans AggregateRoot::reconstituteFrom().
 *
 * @implements \IteratorAggregate<int, DomainEvent>
 */
final class EventStream implements \IteratorAggregate, \Countable
{
    /** @var array<int, DomainEvent> */
    private readonly array $events;

    /**
     * @param array<int, DomainEvent> $events Liste ordonnee d'evenements de domaine
     */
    public function __construct(array $events)
    {
        $this->events = array_values($events);
    }

    /**
     * @return \ArrayIterator<int, DomainEvent>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->events);
    }

    public function count(): int
    {
        return count($this->events);
    }
}
