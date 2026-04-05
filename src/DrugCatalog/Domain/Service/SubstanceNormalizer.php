<?php

declare(strict_types=1);

namespace App\DrugCatalog\Domain\Service;

/**
 * Normalise une substance active BDPM vers sa DCI (Denomination Commune
 * Internationale) utilisee par le Thesaurus ANSM des interactions.
 *
 * Probleme resolu : la BDPM stocke la forme saline (CHLORHYDRATE D'AMIODARONE,
 * WARFARINE SODIQUE) alors que le Thesaurus ANSM utilise la DCI simplifiee
 * (AMIODARONE, WARFARINE). Sans normalisation, aucune interaction ne matcherait.
 *
 * Strategie hybride (data-driven) :
 *   1. Si une Fraction Therapeutique (FT) est liee a la SA dans le fichier
 *      CIS_COMPO, on l'utilise (donnee officielle ANSM).
 *   2. Sinon, application en cascade de patterns regex (sels + hydrates).
 *   3. Sinon, la SA est deja une DCI : retournee inchangee.
 *
 * Pur, sans etat : testable unitairement, injectable partout.
 */
final readonly class SubstanceNormalizer
{
    /**
     * Ordre critique : hydrates terminaux en premier (pour permettre la cascade
     * sel + hydrate : "PANTOPRAZOLE SODIQUE SESQUIHYDRATE" → ... SODIQUE → DCI),
     * puis suffixes sels, puis suffixes parentheses, puis prefixes.
     *
     * Flag /u : gere les accents UTF-8 (É dans CILEXÉTIL, HÉMIHYDRATÉ).
     */
    private const array NORMALIZATION_PATTERNS = [
        // 1. Strip terminal : hydrates et BASE
        '/\s+(MONOHYDRAT[ÉE]|DIHYDRAT[ÉE]|SESQUIHYDRAT[ÉE]|H[ÉE]MIHYDRAT[ÉE]|ANHYDRE|BASE)$/u',

        // 2. Suffixes sels simples
        '/\s+(SODIQUE|POTASSIQUE|CILEX[ÉE]TIL)$/u',

        // 3. Forme parenthesee : X (CHLORHYDRATE DE) / X (CHLORHYDRATE D')
        '/\s*\(CHLORHYDRATE\s+D(?:E|\')\)$/u',
        '/\s*\(DICHLORHYDRATE\s+D(?:E|\')\)$/u',

        // 4. Prefixes chlorhydrate : DICHLORHYDRATE avant CHLORHYDRATE (ordre critique)
        '/^DICHLORHYDRATE\s+D(?:E\s+|\')/u',
        '/^CHLORHYDRATE\s+D(?:E\s+|\')/u',

        // 5. Autres prefixes sels : "<SEL> DE X" → X
        '/^(?:LYSINATE|FUMARATE|MAL[ÉE]ATE|SUCCINATE|TARTRATE|SULFATE|PHOSPHATE|AC[ÉE]TATE|NITRATE|BROMHYDRATE)\s+D(?:E\s+|\')/u',
    ];

    public function normalize(string $saName, ?string $linkedFt): string
    {
        // Regle 1 : FT officielle ANSM prime toujours
        if (null !== $linkedFt) {
            $trimmed = trim($linkedFt);
            if ('' !== $trimmed) {
                return $trimmed;
            }
        }

        // Regle 2 : cascade de regex sur la SA
        $name = trim($saName);
        foreach (self::NORMALIZATION_PATTERNS as $pattern) {
            $replaced = preg_replace($pattern, '', $name);
            if (null !== $replaced) {
                $name = $replaced;
            }
        }

        // Regle 3 : si aucun pattern n'a matche, la SA est retournee telle quelle
        return trim($name);
    }
}
