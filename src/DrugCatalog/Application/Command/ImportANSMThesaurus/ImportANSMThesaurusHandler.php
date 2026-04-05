<?php

declare(strict_types=1);

namespace App\DrugCatalog\Application\Command\ImportANSMThesaurus;

use App\DrugCatalog\Domain\Model\DrugInteraction;
use App\DrugCatalog\Domain\Model\TherapeuticClassMember;
use App\DrugCatalog\Domain\Port\DrugInteractionRepositoryInterface;
use App\DrugCatalog\Domain\Port\TherapeuticClassRepositoryInterface;
use App\DrugCatalog\Domain\Service\SubstanceNormalizer;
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
        private readonly DrugInteractionRepositoryInterface $interactionRepository,
        private readonly TherapeuticClassRepositoryInterface $classRepository,
        private readonly SubstanceNormalizer $normalizer,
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

        $interactionsImported = 0;
        $membersImported = 0;
        $operations = 0;
        $this->connection->beginTransaction();
        try {
            foreach ($this->parser->parse($text) as $item) {
                if ($item instanceof DrugInteraction) {
                    $this->interactionRepository->save($item);
                    ++$interactionsImported;
                } elseif ($item instanceof TherapeuticClassMember) {
                    // Normalise la forme saline ANSM vers DCI (ex. CANDESARTAN CILEXETIL
                    // -> CANDESARTAN) pour aligner avec drugs.normalized_substances.
                    $normalized = mb_strtoupper($this->normalizer->normalize($item->substance, null), 'UTF-8');
                    $this->classRepository->save(new TherapeuticClassMember($item->className, $normalized));
                    ++$membersImported;
                }
                ++$operations;

                if (0 === $operations % self::BATCH_SIZE) {
                    $this->connection->commit();
                    $this->connection->beginTransaction();
                    $this->logger->info('ANSM Thesaurus import progress', [
                        'interactions' => $interactionsImported,
                        'class_members' => $membersImported,
                    ]);
                }
            }
            $this->connection->commit();
        } catch (\Throwable $e) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            throw $e;
        }

        $this->logger->info('ANSM Thesaurus import completed', [
            'interactions' => $interactionsImported,
            'class_members' => $membersImported,
        ]);
    }
}
