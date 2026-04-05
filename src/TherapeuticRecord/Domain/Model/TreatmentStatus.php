<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Model;

/**
 * Statut d'un traitement dans le bilan therapeutique.
 *
 * - Active : traitement en cours (pris par le patient)
 * - Paused : traitement temporairement suspendu
 * - Stopped : traitement arrete definitivement
 * - Completed : traitement termine (cure finie)
 */
enum TreatmentStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Stopped = 'stopped';
    case Completed = 'completed';
}
