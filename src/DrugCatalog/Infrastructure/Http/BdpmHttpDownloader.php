<?php

declare(strict_types=1);

namespace App\DrugCatalog\Infrastructure\Http;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Telecharge les fichiers TSV de la BDPM (ANSM) vers un repertoire local.
 *
 * Source : https://base-donnees-publique.medicaments.gouv.fr/
 *
 * Les fichiers sources sont en ISO-8859-15 : on les ecrit tels quels,
 * la conversion UTF-8 est faite par le BdpmTsvParser.
 */
final readonly class BdpmHttpDownloader
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private string $cisUrl,
        private string $compoUrl,
        private string $downloadDir,
    ) {
    }

    /**
     * @throws BdpmDownloadException si une erreur reseau ou disque empeche le telechargement
     */
    public function download(): BdpmDownloadResult
    {
        $this->ensureDirectoryExists();

        $cisPath = $this->downloadDir.'/CIS_bdpm.txt';
        $compoPath = $this->downloadDir.'/CIS_COMPO_bdpm.txt';

        $this->fetch($this->cisUrl, $cisPath);
        $this->fetch($this->compoUrl, $compoPath);

        return new BdpmDownloadResult($cisPath, $compoPath);
    }

    private function ensureDirectoryExists(): void
    {
        if (is_dir($this->downloadDir)) {
            return;
        }

        if (!@mkdir($this->downloadDir, 0755, true) && !is_dir($this->downloadDir)) {
            throw new BdpmDownloadException(
                sprintf('Impossible de creer le repertoire de telechargement : %s', $this->downloadDir),
            );
        }
    }

    private function fetch(string $url, string $destinationPath): void
    {
        try {
            $response = $this->httpClient->request('GET', $url);
            $content = $response->getContent();
        } catch (ExceptionInterface $e) {
            throw new BdpmDownloadException(
                sprintf('Echec du telechargement BDPM depuis %s : %s', $url, $e->getMessage()),
                previous: $e,
            );
        }

        if (false === @file_put_contents($destinationPath, $content)) {
            throw new BdpmDownloadException(
                sprintf('Impossible d\'ecrire le fichier BDPM : %s', $destinationPath),
            );
        }
    }
}
