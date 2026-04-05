<?php

declare(strict_types=1);

namespace App\DrugCatalog\Domain\Model;

/**
 * Read model : appartenance d'une substance active a une classe therapeutique
 * telle que declaree dans le Thesaurus ANSM.
 *
 * Exemple : ('ANTIVITAMINES K', 'WARFARINE').
 *
 * className et substance sont des chaines libres car le Thesaurus n'a pas de
 * taxonomie normalisee : c'est le texte extrait du PDF, uppercase/trim.
 */
final readonly class TherapeuticClassMember
{
    public function __construct(
        public string $className,
        public string $substance,
    ) {
    }
}
