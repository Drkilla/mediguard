<?php

declare(strict_types=1);

namespace App\DrugCatalog\Domain\Model;

use App\SharedKernel\Domain\ActiveSubstance;
use App\SharedKernel\Domain\CISCode;

/**
 * Read model representant une specialite pharmaceutique (BDPM/ANSM).
 *
 * Ce n'est PAS un Aggregate : pas d'Event Sourcing, pas de comportement metier.
 * Uniquement un DTO immutable alimente par l'import batch de la BDPM
 * et consomme en lecture par les autres Bounded Contexts.
 *
 * Identite : code CIS (Code Identifiant de Specialite, 8 chiffres).
 */
final readonly class Drug
{
    /**
     * @param array<int, ActiveSubstance> $activeSubstances au moins une substance
     * @param array<int, string>          $administrationRoutes voies d'administration (voie orale, IV, etc.)
     */
    public function __construct(
        public CISCode $cisCode,
        public string $denomination,
        public array $activeSubstances,
        public ?string $atcCode,
        public array $administrationRoutes,
        public MarketingStatus $marketingStatus,
        public \DateTimeImmutable $updatedAt,
    ) {
    }
}
