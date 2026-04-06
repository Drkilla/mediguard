<?php

declare(strict_types=1);

namespace App\AlertDecision\Domain\Exception;

use App\AlertDecision\Domain\Model\AlertStatus;

/**
 * Exception levee lorsqu'une transition d'etat invalide
 * est tentee sur une alerte clinique.
 */
final class InvalidAlertTransitionException extends \DomainException
{
    public static function fromTo(AlertStatus $from, AlertStatus $to): self
    {
        return new self(
            sprintf(
                'Transition invalide : impossible de passer du statut %s au statut %s.',
                $from->value,
                $to->value,
            ),
        );
    }
}
