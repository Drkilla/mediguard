<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain;

/**
 * Substance active (DCI — denomination commune internationale).
 *
 * Value Object representant le principe actif d'un medicament.
 * Utilise a travers les Bounded Contexts TherapeuticRecord,
 * InteractionAnalysis et AlertDecision.
 *
 * Immutable, constructeur prive, creation via named constructor.
 *
 * @invariant Le nom n'est jamais vide ni compose uniquement d'espaces.
 * @invariant La comparaison d'egalite est case-insensitive (normalisation DCI).
 */
final readonly class ActiveSubstance
{
    private function __construct(
        private string $value,
    ) {
    }

    /**
     * Cree une ActiveSubstance depuis son nom (DCI).
     *
     * @throws \InvalidArgumentException si le nom est vide ou ne contient que des espaces
     */
    public static function fromString(string $name): self
    {
        if ('' === trim($name)) {
            throw new \InvalidArgumentException(
                'Le nom de la substance active ne peut pas etre vide.',
            );
        }

        return new self($name);
    }

    public function name(): string
    {
        return $this->value;
    }

    /**
     * Comparaison case-insensitive (les DCI sont normalises).
     */
    public function equals(self $other): bool
    {
        return strtolower($this->value) === strtolower($other->value);
    }
}
