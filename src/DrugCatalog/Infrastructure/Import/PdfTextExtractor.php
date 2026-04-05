<?php

declare(strict_types=1);

namespace App\DrugCatalog\Infrastructure\Import;

/**
 * Port d'extraction de texte depuis un PDF.
 *
 * L'implementation par defaut (PdfToTextConverter) utilise pdftotext (poppler-utils).
 * Cette abstraction existe principalement pour permettre la substitution en tests.
 */
interface PdfTextExtractor
{
    public function convert(string $pdfPath): string;
}
