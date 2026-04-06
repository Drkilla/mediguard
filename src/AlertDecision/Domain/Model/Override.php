<?php

declare(strict_types=1);

namespace App\AlertDecision\Domain\Model;

use App\SharedKernel\Domain\UserId;

/**
 * Surcharge d'alerte par un professionnel de sante.
 *
 * Value Object composite immutable regroupant l'identite du professionnel
 * ayant surcharge l'alerte, la justification clinique et l'horodatage.
 *
 * @invariant La justification respecte le seuil minimal de 50 caracteres.
 */
final readonly class Override
{
    private function __construct(
        private UserId $overriddenBy,
        private Justification $justification,
        private \DateTimeImmutable $overriddenAt,
    ) {
    }

    public static function create(UserId $overriddenBy, Justification $justification): self
    {
        return new self($overriddenBy, $justification, new \DateTimeImmutable());
    }

    public function overriddenBy(): UserId
    {
        return $this->overriddenBy;
    }

    public function justification(): Justification
    {
        return $this->justification;
    }

    public function overriddenAt(): \DateTimeImmutable
    {
        return $this->overriddenAt;
    }
}
