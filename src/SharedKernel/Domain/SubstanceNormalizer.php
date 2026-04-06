<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain;

/**
 * Normalise les noms de substances pour le lookup d'interactions.
 *
 * La BDPM stocke les DCI avec accents (DOMPERIDONE), le Thesaurus ANSM
 * les stocke sans accents (DOMPERIDONE). Ce normalizer garantit une
 * comparaison coherente en strippant les diacritiques et en uppercasant.
 */
final class SubstanceNormalizer
{
    /**
     * Normalise une substance : trim, uppercase, suppression des diacritiques.
     *
     * Utilise ICU transliterator (ext-intl) : NFD decompose les caracteres
     * composes, [:Nonspacing Mark:] Remove supprime les accents, NFC recompose.
     */
    public static function normalize(string $substance): string
    {
        $trimmed = trim($substance);
        $upper = mb_strtoupper($trimmed, 'UTF-8');

        $transliterated = transliterator_transliterate(
            'NFD; [:Nonspacing Mark:] Remove; NFC',
            $upper,
        );

        if (false === $transliterated) {
            return $upper;
        }

        return $transliterated;
    }
}
