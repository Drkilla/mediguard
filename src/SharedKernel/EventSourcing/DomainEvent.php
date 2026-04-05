<?php

declare(strict_types=1);

namespace App\SharedKernel\EventSourcing;

/**
 * Contrat pour tout evenement de domaine dans MediGuard.
 *
 * Chaque mutation d'etat d'un Aggregate emet un DomainEvent
 * qui sert a la fois de fait historique (Event Store) et de
 * message d'integration entre Bounded Contexts.
 */
interface DomainEvent
{
    /**
     * Date et heure a laquelle l'evenement s'est produit.
     */
    public function occurredOn(): \DateTimeImmutable;

    /**
     * Nom technique de l'evenement (ex: 'treatment_added').
     * Utilise pour la serialisation dans l'Event Store.
     */
    public function eventName(): string;

    /**
     * Serialise les donnees metier de l'evenement en tableau associatif.
     *
     * La cle 'occurred_on' est stockee separement par l'Event Store
     * et ne doit PAS etre incluse ici.
     *
     * @return array<string, mixed>
     */
    public function toPayload(): array;

    /**
     * Reconstruit un evenement depuis son payload serialise.
     *
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload, \DateTimeImmutable $occurredOn): self;
}
