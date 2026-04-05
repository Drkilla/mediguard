<?php

declare(strict_types=1);

namespace App\DrugCatalog\Application\Command\ImportANSMThesaurus;

use App\DrugCatalog\Domain\Port\DrugInteractionRepositoryInterface;
use App\DrugCatalog\Infrastructure\Http\ThesaurusDownloader;
use App\DrugCatalog\Infrastructure\Import\PdfTextExtractor;
use App\DrugCatalog\Infrastructure\Import\ThesaurusANSMParser;
use App\SharedKernel\Application\Command\CommandHandler;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Handler de la commande d'import du Thesaurus ANSM.
 *
 * Orchestre : telechargement (si besoin) -> pdftotext -> parse -> upsert batch.
 *
 * Les interactions sont persistees par batches de 100 dans une transaction
 * pour limiter les round-trips et garantir la consistance de chaque batch.
 */
final class ImportANSMThesaurusHandler implements CommandHandler
{
    private const int BATCH_SIZE = 100;

    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly ThesaurusDownloader $downloader,
        private readonly PdfTextExtractor $extractor,
        private readonly ThesaurusANSMParser $parser,
        private readonly DrugInteractionRepositoryInterface $repository,
        private readonly Connection $connection,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function __invoke(ImportANSMThesaurusCommand $command): void
    {
        $pdfPath = $command->pdfPath ?? $this->downloader->download();
        $this->logger->info('ANSM Thesaurus import started', ['pdf' => $pdfPath]);

        $text = $this->extractor->convert($pdfPath);

        $imported = 0;
        $this->connection->beginTransaction();
        try {
            foreach ($this->parser->parse($text) as $interaction) {
                $this->repository->save($interaction);
                ++$imported;

                if (0 === $imported % self::BATCH_SIZE) {
                    $this->connection->commit();
                    $this->connection->beginTransaction();
                    $this->logger->info('ANSM Thesaurus import progress', ['imported' => $imported]);
                }
            }
            $this->connection->commit();
        } catch (\Throwable $e) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            throw $e;
        }

        $this->logger->info('ANSM Thesaurus import completed', ['total' => $imported]);
    }
}
