<?php

declare(strict_types=1);

namespace App\SharedKernel\EventSourcing;

/**
 * Racine d'agregat Event Sourced.
 *
 * Chaque Aggregate concrete herite de cette classe et implemente
 * des methodes apply{NomEvent} pour chaque type d'evenement qu'il produit.
 *
 * Invariants :
 * - Toute mutation d'etat passe obligatoirement par recordThat()
 * - La reconstitution depuis l'EventStream ne genere aucun uncommitted event
 * - La version s'incremente uniquement lors de la reconstitution (events deja persistes)
 *
 * Convention apply :
 *   Pour un event de classe App\TherapeuticRecord\Domain\Event\TreatmentAdded,
 *   la methode appelee sera applyTreatmentAdded(TreatmentAdded $event).
 *
 * @phpstan-consistent-constructor
 */
abstract class AggregateRoot
{
    /** @var array<int, DomainEvent> */
    private array $uncommittedEvents = [];

    private int $version = 0;

    /**
     * Identifiant unique de l'agregat.
     */
    abstract public function aggregateId(): string;

    /**
     * Version courante de l'agregat (nombre d'events persistes rejoues).
     * Note : les uncommitted events ne sont PAS comptes dans la version.
     */
    public function aggregateVersion(): int
    {
        return $this->version;
    }

    /**
     * Evenements enregistres depuis la derniere persistence.
     *
     * @return array<int, DomainEvent>
     */
    public function uncommittedEvents(): array
    {
        return $this->uncommittedEvents;
    }

    /**
     * Vide la liste des evenements non commites.
     * A appeler apres persistence reussie dans l'Event Store.
     */
    public function flushEvents(): void
    {
        $this->uncommittedEvents = [];
    }

    /**
     * Enregistre un nouvel evenement : applique le changement d'etat
     * puis stocke l'event dans la liste des uncommitted.
     */
    protected function recordThat(DomainEvent $event): void
    {
        $this->applyEvent($event);
        $this->uncommittedEvents[] = $event;
    }

    /**
     * Reconstitue un agregat depuis un flux d'evenements historiques.
     *
     * Chaque event est rejoue via la convention apply, la version
     * s'incremente, mais aucun event n'est marque comme uncommitted.
     */
    public static function reconstituteFrom(EventStream $stream): static
    {
        $aggregate = new static();

        foreach ($stream as $event) {
            $aggregate->applyEvent($event);
            $aggregate->version++;
        }

        return $aggregate;
    }

    /**
     * Dispatch l'event vers la methode apply{ShortClassName} de l'agregat concret.
     *
     * Ex: FakeEvent -> applyFakeEvent()
     *     TreatmentAdded -> applyTreatmentAdded()
     *
     * @throws \BadMethodCallException si la methode apply n'existe pas
     */
    private function applyEvent(DomainEvent $event): void
    {
        $fqcn = get_class($event);
        $shortName = str_contains($fqcn, '\\')
            ? substr((string) strrchr($fqcn, '\\'), 1)
            : $fqcn;
        $method = 'apply' . $shortName;

        if (!method_exists($this, $method)) {
            throw new \BadMethodCallException(sprintf(
                'Missing apply method "%s::%s()" for event "%s". '
                . 'Each event must have a corresponding apply method in the aggregate.',
                static::class,
                $method,
                $fqcn,
            ));
        }

        $this->$method($event);
    }
}
