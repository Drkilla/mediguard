<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Model;

use App\SharedKernel\Domain\ActiveSubstance;
use App\SharedKernel\Domain\CISCode;

/**
 * Reference a un medicament dans le bilan therapeutique.
 *
 * Value Object composite immutable portant le code CIS (identifiant BDPM),
 * la denomination commerciale et la ou les substances actives (DCI).
 *
 * Deux DrugReference sont consideres egaux si leur CISCode est identique
 * (une meme specialite pharmaceutique = meme composition).
 *
 * @invariant Au moins une substance active est requise.
 * @invariant La denomination ne peut pas etre vide.
 */
final readonly class DrugReference
{
    /**
     * @param array<int, ActiveSubstance> $activeSubstances
     */
    private function __construct(
        private CISCode $cisCode,
        private string $denomination,
        private array $activeSubstances,
    ) {
    }

    /**
     * Cree une reference medicament.
     *
     * @param ActiveSubstance ...$substances au moins une substance active requise
     *
     * @throws \InvalidArgumentException si la denomination est vide ou aucune substance fournie
     */
    public static function create(CISCode $cisCode, string $denomination, ActiveSubstance ...$substances): self
    {
        if ('' === trim($denomination)) {
            throw new \InvalidArgumentException(
                'La denomination du medicament ne peut pas etre vide.',
            );
        }

        if ([] === $substances) {
            throw new \InvalidArgumentException(
                'Un medicament doit avoir au moins une substance active.',
            );
        }

        return new self($cisCode, $denomination, array_values($substances));
    }

    public function cisCode(): CISCode
    {
        return $this->cisCode;
    }

    public function denomination(): string
    {
        return $this->denomination;
    }

    /**
     * @return array<int, ActiveSubstance>
     */
    public function activeSubstances(): array
    {
        return $this->activeSubstances;
    }

    /**
     * Egalite par CISCode (meme specialite pharmaceutique).
     */
    public function equals(self $other): bool
    {
        return $this->cisCode->equals($other->cisCode);
    }
}
