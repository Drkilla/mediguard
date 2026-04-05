<?php

declare(strict_types=1);

namespace App\DrugCatalog\Application\Command\ImportANSMThesaurus;

use App\SharedKernel\Application\Command\Command;

/**
 * Commande d'import du Thesaurus ANSM des interactions medicamenteuses.
 *
 * Si pdfPath est null, le handler telechargera le PDF depuis l'URL officielle
 * ANSM via ThesaurusDownloader. Fournir un chemin local permet les tests
 * d'integration et les replays depuis un PDF deja telecharge.
 */
final readonly class ImportANSMThesaurusCommand implements Command
{
    public function __construct(
        public ?string $pdfPath = null,
    ) {
    }
}
