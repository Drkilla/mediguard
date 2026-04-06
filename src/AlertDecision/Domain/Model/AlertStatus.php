<?php

declare(strict_types=1);

namespace App\AlertDecision\Domain\Model;

/**
 * Statut du cycle de vie d'une alerte clinique.
 *
 * Machine a etats :
 *   PENDING -> ACKNOWLEDGED -> OVERRIDDEN -> RESOLVED
 *   PENDING -> OVERRIDDEN -> RESOLVED
 *   PENDING -> RESOLVED
 *   ACKNOWLEDGED -> RESOLVED
 */
enum AlertStatus: string
{
    case PENDING = 'PENDING';
    case ACKNOWLEDGED = 'ACKNOWLEDGED';
    case OVERRIDDEN = 'OVERRIDDEN';
    case RESOLVED = 'RESOLVED';
}
