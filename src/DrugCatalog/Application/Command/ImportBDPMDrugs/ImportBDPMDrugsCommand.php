<?php

declare(strict_types=1);

namespace App\DrugCatalog\Application\Command\ImportBDPMDrugs;

use App\SharedKernel\Application\Command\Command;

/**
 * Commande d'import du catalogue des specialites pharmaceutiques BDPM.
 *
 * Si cisFilePath et compoFilePath sont null, le handler telechargera
 * les fichiers depuis base-donnees-publique.medicaments.gouv.fr via
 * le BdpmHttpDownloader.
 *
 * Fournir des chemins locaux permet les tests d'integration avec
 * fixtures et les replays depuis des fichiers deja telecharges.
 */
final readonly class ImportBDPMDrugsCommand implements Command
{
    public function __construct(
        public ?string $cisFilePath = null,
        public ?string $compoFilePath = null,
    ) {
    }
}
