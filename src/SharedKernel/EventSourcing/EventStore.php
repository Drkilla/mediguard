<?php

declare(strict_types=1);

namespace App\SharedKernel\EventSourcing;

/**
 * Port de persistence pour les Domain Events.
 *
 * Contrat abstrait d'un Event Store : une implementation concrete
 * (PostgreSQL, InMemory, etc.) garantit l'append-only, l'ordering,
 * et la concurrence optimiste via expectedVersion.
 */
interface EventStore
{
    /**
     * Ajoute un flux d'evenements a la fin du stream d'un agregat.
     *
     * @param string      $aggregateId     identifiant de l'agregat (UUID)
     * @param string      $aggregateType   type d'agregat (nom de classe court, ex: PatientTherapeuticRecord)
     * @param EventStream $events          evenements a persister
     * @param int         $expectedVersion version attendue de l'agregat (0 pour creation, N pour N events deja persistes)
     *
     * @throws ConcurrencyException si la version attendue ne correspond pas a l'etat courant
     */
    public function append(
        string $aggregateId,
        string $aggregateType,
        EventStream $events,
        int $expectedVersion,
    ): void;

    /**
     * Charge l'integralite du flux d'evenements d'un agregat, ordonne par version croissante.
     *
     * Le filtrage par aggregateType garantit l'isolation entre deux Aggregates
     * partageant le meme identifiant (ex: PatientTherapeuticRecord et
     * PatientInteractionReport utilisent tous deux PatientId).
     *
     * Retourne un EventStream vide si l'agregat n'existe pas.
     */
    public function load(string $aggregateId, string $aggregateType): EventStream;
}
