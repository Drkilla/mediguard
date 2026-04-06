<?php

declare(strict_types=1);

namespace App\AlertDecision\Domain\Model;

use Symfony\Component\Uid\Uuid;

/**
 * Identifiant unique d'une alerte clinique (UUID v4).
 *
 * Value Object immutable du Bounded Context Alert & Decision.
 *
 * @invariant La valeur encapsulee est toujours un UUID v4 valide.
 */
final readonly class AlertId
{
    private function __construct(
        private string $value,
    ) {
    }

    /**
     * Genere un nouvel identifiant d'alerte (UUID v4).
     */
    public static function generate(): self
    {
        return new self(Uuid::v4()->toRfc4122());
    }

    /**
     * Cree un AlertId depuis une chaine UUID existante.
     *
     * @throws \InvalidArgumentException si la chaine n'est pas un UUID valide
     */
    public static function fromString(string $value): self
    {
        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException(
                sprintf('"%s" n\'est pas un UUID valide pour un identifiant d\'alerte.', $value),
            );
        }

        return new self($value);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
