<?php

declare(strict_types=1);

namespace App\DrugCatalog\Infrastructure\Import;

use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Wrapper minimaliste sur pdftotext (poppler-utils).
 *
 * Lit un fichier PDF et retourne son contenu texte brut en conservant
 * l'ordre de lecture. L'option -layout est importante pour le Thesaurus
 * ANSM car il preserve la structure visuelle (protagonistes en colonne
 * + interactions prefixees par "+ ").
 */
final readonly class PdfToTextConverter implements PdfTextExtractor
{
    private const int PROCESS_TIMEOUT_SECONDS = 120;

    public function convert(string $pdfPath): string
    {
        if (!is_readable($pdfPath)) {
            throw new \RuntimeException(sprintf('Fichier PDF illisible : %s', $pdfPath));
        }

        $process = new Process(['pdftotext', '-layout', '-enc', 'UTF-8', $pdfPath, '-']);
        $process->setTimeout(self::PROCESS_TIMEOUT_SECONDS);

        try {
            $process->mustRun();
        } catch (ProcessFailedException $e) {
            throw new \RuntimeException(
                sprintf('Echec de pdftotext sur %s : %s', $pdfPath, $e->getMessage()),
                previous: $e,
            );
        }

        return $process->getOutput();
    }
}
