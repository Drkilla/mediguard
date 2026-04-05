<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain;

/**
 * Code CIS (Code Identifiant de Specialite).
 *
 * Identifiant unique attribue par la BDPM/ANSM a chaque specialite
 * pharmaceutique francaise. Compose de exactement 8 chiffres.
 *
 * Value Object immutable, constructeur prive, creation via named constructor.
 *
 * @invariant La valeur est toujours une chaine de exactement 8 chiffres.
 */
final readonly class CISCode
{
    private const string PATTERN = '/^\d{8}$/';

    private function __construct(
        private string $value,
    ) {
    }

    /**
     * Cree un CISCode depuis une chaine.
     *
     * @throws \InvalidArgumentException si le code ne correspond pas au format 8 chiffres
     */
    public static function fromString(string $value): self
    {
        if (1 !== preg_match(self::PATTERN, $value)) {
            throw new \InvalidArgumentException(
                sprintf('"%s" n\'est pas un Code CIS valide (8 chiffres attendus).', $value),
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
