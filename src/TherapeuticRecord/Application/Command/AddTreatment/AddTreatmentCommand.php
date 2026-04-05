<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Application\Command\AddTreatment;

use App\SharedKernel\Application\Command\Command;

/**
 * Commande d'ajout d'un traitement au bilan therapeutique d'un patient.
 *
 * DTO primitives conforme au contrat CQRS : la frontiere applicative
 * parle en scalaires, le handler reconstruit les Value Objects du domaine.
 */
final readonly class AddTreatmentCommand implements Command
{
    /**
     * @param list<string> $activeSubstances noms DCI, au moins une substance
     */
    public function __construct(
        public string $patientId,
        public string $treatmentId,
        public string $drugCisCode,
        public string $drugDenomination,
        public array $activeSubstances,
        public string $posologyDose,
        public string $posologyFrequency,
        public string $posologyRoute,
    ) {
    }
}
