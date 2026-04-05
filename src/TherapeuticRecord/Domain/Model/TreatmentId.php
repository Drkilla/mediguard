<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Model;

use Symfony\Component\Uid\Uuid;

/**
 * Identifiant unique d'un traitement (UUID v4).
 *
 * Value Object local au Bounded Context Therapeutic Record.
 * Immutable, constructeur prive, creation via named constructors uniquement.
 *
 * @invariant La valeur encapsulee est toujours un UUID v4 valide.
 */
final readonly class TreatmentId
{
    private function __construct(
        private string $value,
    ) {
    }

    /**
     * Genere un nouvel identifiant de traitement (UUID v4).
     */
    public static function generate(): self
    {
        return new self(Uuid::v4()->toRfc4122());
    }

    /**
     * Cree un TreatmentId depuis une chaine UUID existante.
     *
     * @throws \InvalidArgumentException si la chaine n'est pas un UUID valide
     */
    public static function fromString(string $value): self
    {
        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException(
                sprintf('"%s" n\'est pas un UUID valide pour un identifiant de traitement.', $value),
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
