<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Model;

/**
 * Motif de modification d'une posologie — Value Object immutable.
 *
 * Represente la raison medicale pour laquelle la posologie d'un traitement
 * est modifiee (ex: ajustement suite a resultat INR, adaptation renale, etc.).
 * Le motif doit etre suffisamment descriptif (minimum 10 caracteres).
 *
 * @invariant Le motif ne peut pas etre vide.
 * @invariant Le motif doit contenir au moins 10 caracteres.
 */
final readonly class ModificationReason
{
    private function __construct(
        private string $reason,
    ) {
    }

    /**
     * @throws \InvalidArgumentException si le motif est vide ou inferieur a 10 caracteres
     */
    public static function fromString(string $reason): self
    {
        if ($reason === '') {
            throw new \InvalidArgumentException(
                'Le motif de modification de posologie ne peut pas etre vide.',
            );
        }

        if (mb_strlen($reason) < 10) {
            throw new \InvalidArgumentException(
                sprintf(
                    'Le motif de modification doit contenir au moins 10 caracteres, %d fourni(s).',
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
