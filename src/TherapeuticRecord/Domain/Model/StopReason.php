<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Model;

/**
 * Motif d'arret d'un traitement — Value Object immutable.
 *
 * Represente la raison medicale pour laquelle un traitement est arrete.
 * Le motif doit etre suffisamment descriptif (minimum 10 caracteres)
 * pour garantir la tracabilite pharmaceutique.
 *
 * @invariant Le motif ne peut pas etre vide.
 * @invariant Le motif doit contenir au moins 10 caracteres.
 */
final readonly class StopReason
{
    private function __construct(
        private string $reason,
    ) {
    }

    /**
     * Cree un motif d'arret depuis une chaine de caracteres.
     *
     * @throws \InvalidArgumentException si le motif est vide ou inferieur a 10 caracteres
     */
    public static function fromString(string $reason): self
    {
        if ($reason === '') {
            throw new \InvalidArgumentException(
                'Le motif d\'arret du traitement ne peut pas etre vide.',
            );
        }

        if (mb_strlen($reason) < 10) {
            throw new \InvalidArgumentException(
                sprintf(
                    'Le motif d\'arret doit contenir au moins 10 caracteres, %d fourni(s).',
                    mb_strlen($reason),
                ),
            );
        }

        return new self($reason);
    }

    public function reason(): string
    {
        return $this->reason;
    }
}
