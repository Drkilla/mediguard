<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Exception;

use App\SharedKernel\Domain\CISCode;

/**
 * Exception levee lorsqu'un traitement avec le meme CISCode est deja actif
 * dans le bilan therapeutique du patient.
 *
 * Invariant de l'agregat PatientTherapeuticRecord : un patient ne peut pas
 * avoir deux traitements actifs pour la meme specialite pharmaceutique.
 */
final class DuplicateTreatmentException extends \DomainException
{
    /**
     * Named constructor : doublon detecte pour un medicament identifie par son code CIS.
     */
    public static function forDrug(CISCode $cisCode): self
    {
        return new self(
            sprintf(
                'Un traitement actif existe deja pour le medicament CIS %s.',
                $cisCode->toString(),
            ),
        );
    }
}
