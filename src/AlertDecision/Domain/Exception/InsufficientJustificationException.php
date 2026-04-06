<?php

declare(strict_types=1);

namespace App\AlertDecision\Domain\Exception;

/**
 * Exception levee lorsqu'une justification clinique est trop courte
 * pour valider un override d'alerte.
 *
 * Seuil minimal : 50 caracteres, conformement aux exigences de tracabilite
 * reglementaire pharmaceutique.
 */
final class InsufficientJustificationException extends \DomainException
{
    public static function tooShort(int $length, int $minimum): self
    {
        return new self(
            sprintf(
                'La justification clinique doit contenir au moins %d caracteres (%d fournis).',
                $minimum,
                $length,
            ),
        );
    }
}
