<?php

declare(strict_types=1);

namespace App\AlertDecision\Domain\Model;

use App\AlertDecision\Domain\Exception\InsufficientJustificationException;

/**
 * Justification clinique fournie lors d'un override d'alerte.
 *
 * Value Object immutable avec validation de longueur minimale.
 * Le professionnel de sante doit fournir une justification detaillee
 * pour passer outre une alerte d'interaction medicamenteuse.
 *
 * @invariant La justification contient au moins 50 caracteres.
 */
final readonly class Justification
{
    private const int MINIMUM_LENGTH = 50;

    private function __construct(
        private string $value,
    ) {
    }

    /**
     * Cree une justification depuis une chaine de caracteres.
     *
     * @throws InsufficientJustificationException si la justification fait moins de 50 caracteres
     */
    public static function fromString(string $value): self
    {
        if (mb_strlen($value, 'UTF-8') < self::MINIMUM_LENGTH) {
            throw InsufficientJustificationException::tooShort(mb_strlen($value, 'UTF-8'), self::MINIMUM_LENGTH);
        }

        return new self($value);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
