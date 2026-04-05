<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Exception;

use App\TherapeuticRecord\Domain\Model\TreatmentId;

/**
 * Exception levee lorsqu'on tente d'arreter un traitement
 * qui est deja en statut Stopped dans le bilan therapeutique.
 */
final class TreatmentAlreadyStoppedException extends \DomainException
{
    /**
     * Named constructor : traitement deja arrete.
     */
    public static function forTreatmentId(TreatmentId $id): self
    {
        return new self(
            sprintf(
                'Le traitement %s est deja arrete.',
                $id->toString(),
            ),
        );
    }
}
