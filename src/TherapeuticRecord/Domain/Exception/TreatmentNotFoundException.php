<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Exception;

use App\TherapeuticRecord\Domain\Model\TreatmentId;

/**
 * Exception levee lorsqu'un traitement reference n'existe pas
 * dans le bilan therapeutique du patient.
 */
final class TreatmentNotFoundException extends \DomainException
{
    /**
     * Named constructor : traitement introuvable par son identifiant.
     */
    public static function forTreatmentId(TreatmentId $id): self
    {
        return new self(
            sprintf(
                'Aucun traitement trouve avec l\'identifiant %s dans le bilan therapeutique.',
                $id->toString(),
            ),
        );
    }
}
