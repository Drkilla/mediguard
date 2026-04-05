<?php

declare(strict_types=1);

namespace App\Tests\Unit\SharedKernel\EventSourcing;

use App\SharedKernel\EventSourcing\AggregateRoot;

/**
 * Fake Aggregate pour les tests du SharedKernel EventSourcing.
 * Expose les methodes protegees de AggregateRoot pour verification.
 */
final class FakeAggregate extends AggregateRoot
{
    private string $id = 'fake-aggregate-id';
    private string $lastPayload = '';

    public function aggregateId(): string
    {
        return $this->id;
    }

    /**
     * Factory method pour creer un nouvel aggregate et enregistrer un event.
     */
    public static function createWith(string $payload): self
    {
        $aggregate = new self();
        $aggregate->recordThat(new FakeEvent($payload));

        return $aggregate;
    }

    /**
     * Enregistre un nouvel event sur l'aggregate existant.
     */
    public function doSomething(string $payload): void
    {
        $this->recordThat(new FakeEvent($payload));
    }

    public function lastPayload(): string
    {
        return $this->lastPayload;
    }

    /**
     * Applique l'event sur l'etat interne de l'aggregate.
     * Convention : methode apply[NomEvent] appelee par AggregateRoot.
     */
    protected function applyFakeEvent(FakeEvent $event): void
    {
        $this->lastPayload = $event->payload();
    }
}
