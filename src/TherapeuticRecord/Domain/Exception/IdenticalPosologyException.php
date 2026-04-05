<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Exception;

use App\TherapeuticRecord\Domain\Model\TreatmentId;

/**
 * Exception levee lorsqu'on tente de modifier la posologie d'un traitement
 * avec une posologie identique a celle deja en cours.
 *
 * Indique un bug dans le code appelant : la couche Application
 * ne devrait pas soumettre une modification sans changement.
 */
final class IdenticalPosologyException extends \DomainException
{
    /**
     * Named constructor : posologie identique pour le traitement donne.
     */
    public static function forTreatmentId(TreatmentId $id): self
    {
        return new self(
            sprintf(
                'La nouvelle posologie est identique a la posologie actuelle du traitement %s.',
                $id->toString(),
            ),
        );
    }
}
