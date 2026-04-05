<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Model;

/**
 * Posologie d'un traitement.
 *
 * Value Object immutable representant la dose, la frequence et la voie
 * d'administration d'un medicament prescrit.
 *
 * @invariant Dose, frequence et voie ne peuvent pas etre vides.
 */
final readonly class Posology
{
    private function __construct(
        private string $dose,
        private string $frequency,
        private string $route,
    ) {
    }

    /**
     * Cree une posologie.
     *
     * @throws \InvalidArgumentException si un champ est vide
     */
    public static function create(string $dose, string $frequency, string $route): self
    {
        if ('' === trim($dose)) {
            throw new \InvalidArgumentException('La dose ne peut pas etre vide.');
        }

        if ('' === trim($frequency)) {
            throw new \InvalidArgumentException('La frequence ne peut pas etre vide.');
        }

        if ('' === trim($route)) {
            throw new \InvalidArgumentException('La voie d\'administration ne peut pas etre vide.');
        }

        return new self($dose, $frequency, $route);
    }

    public function dose(): string
    {
        return $this->dose;
    }

    public function frequency(): string
    {
        return $this->frequency;
    }

    public function route(): string
    {
        return $this->route;
    }

    public function equals(self $other): bool
    {
        return $this->dose === $other->dose
            && $this->frequency === $other->frequency
            && $this->route === $other->route;
    }
}
