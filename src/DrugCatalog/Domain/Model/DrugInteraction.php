<?php

declare(strict_types=1);

namespace App\DrugCatalog\Domain\Model;

/**
 * Read model representant une interaction medicamenteuse du Thesaurus ANSM.
 *
 * Un couple (substanceA, substanceB) + severite + risque clinique + conduite a tenir.
 *
 * substanceA et substanceB sont stockees comme string car dans le Thesaurus
 * ANSM une "partie" peut etre soit une DCI (Warfarine) soit une classe
 * therapeutique (Anticoagulants oraux). Le typage semantique interviendra
 * eventuellement dans le Bounded Context InteractionAnalysis.
 */
final readonly class DrugInteraction
{
    public function __construct(
        public ?int $id,
        public string $substanceA,
        public string $substanceB,
        public Severity $severity,
        public string $clinicalRisk,
        public ?string $mechanism,
        public string $recommendation,
    ) {
    }
}
