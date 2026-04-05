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
}
