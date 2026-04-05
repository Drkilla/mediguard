<?php

declare(strict_types=1);

namespace App\SharedKernel\EventSourcing;

/**
 * Levee quand la version attendue d'un agregat ne correspond plus a l'etat persiste.
 *
 * Indique qu'un autre processus a modifie l'agregat entre son chargement
 * et la tentative de persistence des nouveaux evenements.
 */
final class ConcurrencyException extends \RuntimeException
{
    public static function versionMismatch(
        string $aggregateId,
        int $expectedVersion,
        int $actualVersion,
    ): self {
        return new self(sprintf(
            'Concurrence optimiste : agregat "%s" en version %d, version %d attendue.',
            $aggregateId,
            $actualVersion,
            $expectedVersion,
        ));
    }
}
