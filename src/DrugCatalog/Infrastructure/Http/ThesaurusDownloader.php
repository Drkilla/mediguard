<?php

declare(strict_types=1);

namespace App\DrugCatalog\Infrastructure\Http;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Telecharge le PDF du Thesaurus ANSM vers un repertoire local.
 *
 * Source : https://ansm.sante.fr (URL paramétrable car elle change à chaque
 * mise à jour annuelle du Thesaurus).
 */
final readonly class ThesaurusDownloader
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private string $pdfUrl,
        private string $downloadDir,
    ) {
    }

    /**
     * @throws \RuntimeException si une erreur reseau ou disque empeche le telechargement
     */
    public function download(): string
    {
        $this->ensureDirectoryExists();

        $destination = $this->downloadDir.'/thesaurus.pdf';

        try {
            $response = $this->httpClient->request('GET', $this->pdfUrl);
            $content = $response->getContent();
        } catch (ExceptionInterface $e) {
            throw new \RuntimeException(
                sprintf('Echec du telechargement Thesaurus ANSM depuis %s : %s', $this->pdfUrl, $e->getMessage()),
                previous: $e,
            );
        }

        if (false === @file_put_contents($destination, $content)) {
            throw new \RuntimeException(
                sprintf('Impossible d\'ecrire le fichier Thesaurus : %s', $destination),
            );
        }

        return $destination;
    }

    private function ensureDirectoryExists(): void
    {
        if (is_dir($this->downloadDir)) {
            return;
        }

        if (!@mkdir($this->downloadDir, 0755, true) && !is_dir($this->downloadDir)) {
            throw new \RuntimeException(
                sprintf('Impossible de creer le repertoire de telechargement : %s', $this->downloadDir),
            );
        }
    }
}
