<?php

declare(strict_types=1);

namespace App\SharedKernel\Infrastructure\EventSourcing;

use App\SharedKernel\EventSourcing\DomainEvent;

/**
 * Serialise/deserialise un DomainEvent vers/depuis un payload JSON-compatible.
 *
 * Le registry est manuel (map eventName => FQCN) pour un controle explicite :
 * un renommage de classe force une mise a jour explicite, pas de magie reflection.
 */
final class DomainEventSerializer
{
    /**
     * @param array<string, class-string<DomainEvent>> $registry map eventName => FQCN
     */
    public function __construct(
        private readonly array $registry,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function serialize(DomainEvent $event): array
    {
        return $event->toPayload();
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function deserialize(
        string $eventName,
        array $payload,
        \DateTimeImmutable $occurredOn,
    ): DomainEvent {
        if (!isset($this->registry[$eventName])) {
            throw new \RuntimeException(sprintf(
                'Event "%s" non enregistre dans le DomainEventSerializer. '
                . 'Ajouter le mapping eventName => FQCN dans le registry.',
                $eventName,
            ));
        }

        $fqcn = $this->registry[$eventName];

        return $fqcn::fromPayload($payload, $occurredOn);
    }
}
