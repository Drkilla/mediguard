<?php

declare(strict_types=1);

namespace App\DrugCatalog\Infrastructure\Http;

final readonly class BdpmDownloadResult
{
    public function __construct(
        public string $cisFilePath,
        public string $compoFilePath,
    ) {
    }
}
