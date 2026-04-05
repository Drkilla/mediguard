<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain;

use Symfony\Component\Uid\Uuid;

/**
 * Identifiant unique d'un utilisateur (UUID v4).
 *
 * Value Object partage entre tous les Bounded Contexts.
 * Represente un acteur du systeme : patient, pharmacien, prescripteur.
 * Utilise pour la tracabilite reglementaire (audit trail, stoppedBy, etc.).
 *
 * @invariant La valeur encapsulee est toujours un UUID v4 valide.
 */
final readonly class UserId
{
    private function __construct(
        private string $value,
    ) {
    }

    public static function generate(): self
    {
        return new self(Uuid::v4()->toRfc4122());
    }

    /**
     * @throws \InvalidArgumentException si la chaine n'est pas un UUID valide
     */
    public static function fromString(string $value): self
    {
        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException(
                sprintf('"%s" n\'est pas un UUID valide pour un identifiant utilisateur.', $value),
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
