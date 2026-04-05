<?php

declare(strict_types=1);

namespace App\DrugCatalog\Application\Command\ImportBDPMDrugs;

use App\DrugCatalog\Domain\Port\DrugRepositoryInterface;
use App\DrugCatalog\Infrastructure\Http\BdpmHttpDownloader;
use App\DrugCatalog\Infrastructure\Import\BdpmTsvParser;
use App\SharedKernel\Application\Command\CommandHandler;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Handler de la commande d'import BDPM.
 *
 * Orchestre : telechargement (si besoin) -> parsing TSV -> upsert batch.
 *
 * Les drugs sont persistes par batches de 500 dans une transaction
 * pour limiter les round-trips et garantir la consistance de chaque batch.
 */
final class ImportBDPMDrugsHandler implements CommandHandler
{
    private const int BATCH_SIZE = 500;

    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly BdpmHttpDownloader $downloader,
        private readonly BdpmTsvParser $parser,
        private readonly DrugRepositoryInterface $repository,
        private readonly Connection $connection,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function __invoke(ImportBDPMDrugsCommand $command): void
    {
        [$cisPath, $compoPath] = $this->resolveFilePaths($command);

        $this->logger->info('BDPM import started', ['cis' => $cisPath, 'compo' => $compoPath]);

        $imported = 0;
        $this->connection->beginTransaction();
        try {
            foreach ($this->parser->parse($cisPath, $compoPath) as $drug) {
                $this->repository->save($drug);
                ++$imported;

                if (0 === $imported % self::BATCH_SIZE) {
                    $this->connection->commit();
                    $this->connection->beginTransaction();
                    $this->logger->info('BDPM import progress', ['imported' => $imported]);
                }
            }
            $this->connection->commit();
        } catch (\Throwable $e) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            throw $e;
        }

        $this->logger->info('BDPM import completed', ['total' => $imported]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveFilePaths(ImportBDPMDrugsCommand $command): array
    {
        if (null !== $command->cisFilePath && null !== $command->compoFilePath) {
            return [$command->cisFilePath, $command->compoFilePath];
        }

        $result = $this->downloader->download();

        return [$result->cisFilePath, $result->compoFilePath];
    }
}
