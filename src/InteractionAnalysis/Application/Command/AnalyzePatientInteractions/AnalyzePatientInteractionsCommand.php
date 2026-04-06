<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Application\Command\AnalyzePatientInteractions;

use App\SharedKernel\Application\Command\Command;

/**
 * Commande declenchant l'analyse d'interactions medicamenteuses pour un patient.
 *
 * Dispatchee automatiquement par l'EventSubscriber lors de tout changement
 * de traitement (ajout, modification, arret) dans le bilan therapeutique.
 */
final readonly class AnalyzePatientInteractionsCommand implements Command
{
    public function __construct(
        public string $patientId,
    ) {
    }
}
