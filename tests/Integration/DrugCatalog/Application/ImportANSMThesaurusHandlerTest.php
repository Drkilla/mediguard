<?php

declare(strict_types=1);

namespace App\Tests\Integration\DrugCatalog\Application;

use App\DrugCatalog\Application\Command\ImportANSMThesaurus\ImportANSMThesaurusCommand;
use App\DrugCatalog\Domain\Model\Severity;
use App\DrugCatalog\Domain\Port\DrugInteractionRepositoryInterface;
use App\DrugCatalog\Infrastructure\Import\PdfTextExtractor;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;

final class ImportANSMThesaurusHandlerTest extends KernelTestCase
{
    private MessageBusInterface $commandBus;
    private DrugInteractionRepositoryInterface $repository;
    private Connection $connection;
    private string $fakePdfPath;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        // Stub du PdfTextExtractor : retourne le texte fixture sans invoquer pdftotext
        $container->set(PdfTextExtractor::class, new class implements PdfTextExtractor {
            public function convert(string $pdfPath): string
            {
                $content = @file_get_contents($pdfPath);

                return false === $content ? '' : $content;
            }
        });

        $commandBus = $container->get('command.bus');
        $repository = $container->get(DrugInteractionRepositoryInterface::class);
        $connection = $container->get('doctrine.dbal.default_connection');

        \assert($commandBus instanceof MessageBusInterface);
        \assert($repository instanceof DrugInteractionRepositoryInterface);
        \assert($connection instanceof Connection);

        $this->commandBus = $commandBus;
        $this->repository = $repository;
        $this->connection = $connection;

        $this->connection->executeStatement('TRUNCATE TABLE drug_interactions RESTART IDENTITY');

        $this->fakePdfPath = sys_get_temp_dir().'/mediguard-thesaurus-test-'.uniqid().'.txt';
    }

    protected function tearDown(): void
    {
        if (file_exists($this->fakePdfPath)) {
            unlink($this->fakePdfPath);
        }
    }

    #[Test]
    public function it_imports_interactions_from_thesaurus_text(): void
    {
        file_put_contents($this->fakePdfPath, <<<'TXT'
ANTICOAGULANTS ORAUX
+ FLUCONAZOLE
                    Augmentation de l'effet anticoagulant et du risque      Contre-indication
                    hémorragique.                                           Surveiller l'INR et adapter la posologie.
AMIODARONE
+ SIMVASTATINE
                    Risque musculaire majoré.                               Association DECONSEILLEE
                                                                            Utiliser une autre statine.
TXT);

        $this->commandBus->dispatch(new ImportANSMThesaurusCommand(pdfPath: $this->fakePdfPath));

        $anticoag = $this->repository->findBySubstances('ANTICOAGULANTS ORAUX', 'FLUCONAZOLE');
        self::assertNotNull($anticoag);
        self::assertSame(Severity::CI, $anticoag->severity);
        self::assertStringContainsString('hémorragique', $anticoag->clinicalRisk);
        self::assertStringContainsString('INR', $anticoag->recommendation);
        self::assertNull($anticoag->mechanism);

        // Bidirectionnel : ordre indifferent au lookup
        $reversed = $this->repository->findBySubstances('FLUCONAZOLE', 'ANTICOAGULANTS ORAUX');
        self::assertNotNull($reversed);
        self::assertSame($anticoag->id, $reversed->id);

        $amio = $this->repository->findBySubstances('AMIODARONE', 'SIMVASTATINE');
        self::assertNotNull($amio);
        self::assertSame(Severity::AD, $amio->severity);
    }

    #[Test]
    public function it_is_idempotent_on_reimport(): void
    {
        file_put_contents($this->fakePdfPath, <<<'TXT'
WARFARINE
+ MICONAZOLE
                    Hémorragies imprévisibles.                              Contre-indication
                                                                            Utiliser un autre antifongique.
TXT);

        $this->commandBus->dispatch(new ImportANSMThesaurusCommand(pdfPath: $this->fakePdfPath));
        $this->commandBus->dispatch(new ImportANSMThesaurusCommand(pdfPath: $this->fakePdfPath));

        $count = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM drug_interactions');
        self::assertSame(1, $count);
    }

    #[Test]
    public function it_updates_severity_on_reimport_with_changes(): void
    {
        file_put_contents($this->fakePdfPath, <<<'TXT'
WARFARINE
+ ASPIRINE
                    Risque hémorragique.                                    A prendre en compte
                                                                            Surveillance clinique.
TXT);
        $this->commandBus->dispatch(new ImportANSMThesaurusCommand(pdfPath: $this->fakePdfPath));

        file_put_contents($this->fakePdfPath, <<<'TXT'
WARFARINE
+ ASPIRINE
                    Risque hémorragique majoré.                             Contre-indication
                                                                            A proscrire absolument.
TXT);
        $this->commandBus->dispatch(new ImportANSMThesaurusCommand(pdfPath: $this->fakePdfPath));

        $interaction = $this->repository->findBySubstances('WARFARINE', 'ASPIRINE');
        self::assertNotNull($interaction);
        self::assertSame(Severity::CI, $interaction->severity);
        self::assertStringContainsString('majoré', $interaction->clinicalRisk);
        self::assertStringContainsString('proscrire', $interaction->recommendation);
    }
}
