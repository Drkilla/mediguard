<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Domain\Service;

use App\InteractionAnalysis\Domain\Model\ActiveTreatments;
use App\InteractionAnalysis\Domain\Model\InteractionReport;
use App\SharedKernel\Domain\PatientId;
use App\TherapeuticRecord\Domain\Model\Treatment;

/**
 * Moteur de detection d'interactions medicamenteuses.
 *
 * Analyse toutes les interactions entre les traitements actifs d'un patient.
 * Pour chaque paire de substances, cherche :
 *   1. Lookup direct substance ↔ substance
 *   2. Lookup via classes therapeutiques (substance ∈ classe → interactions de la classe)
 * Deduplique les resultats (une interaction ne remonte qu'une fois).
 */
interface InteractionEngine
{
    /**
     * Analyse toutes les interactions entre les traitements actifs.
     */
    public function analyzeAll(PatientId $patientId, ActiveTreatments $treatments): InteractionReport;

    /**
     * Analyse incrementale : nouveau traitement vs traitements existants.
     *
     * $existing doit inclure le nouveau traitement (via withTreatment).
     * Le moteur croise uniquement les substances du nouveau traitement
     * contre celles des traitements existants — pas besoin de recroiser les existants entre eux.
     */
    public function analyzeIncremental(
        PatientId $patientId,
        ActiveTreatments $existing,
        Treatment $newTreatment,
    ): InteractionReport;
}
