<?php

declare(strict_types=1);

namespace App\AlertDecision\Domain\Exception;

use App\AlertDecision\Domain\Model\AlertId;

/**
 * Exception levee lorsqu'on tente de resoudre une alerte
 * qui est deja en statut RESOLVED.
 */
final class AlertAlreadyResolvedException extends \DomainException
{
    public static function forAlertId(AlertId $id): self
    {
        return new self(
            sprintf(
                'L\'alerte %s est deja resolue.',
                $id->toString(),
            ),
        );
    }
}
