<?php

declare(strict_types=1);

namespace App\Tests\Integration\DrugCatalog\Application;

use App\DrugCatalog\Application\Command\ImportBDPMDrugs\ImportBDPMDrugsCommand;
use App\DrugCatalog\Domain\Model\MarketingStatus;
use App\DrugCatalog\Domain\Port\DrugRepositoryInterface;
use App\SharedKernel\Domain\ActiveSubstance;
use App\SharedKernel\Domain\CISCode;
use App\Tests\Fixtures\BDPM\BdpmFixtureWriter;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;

final class ImportBDPMDrugsHandlerTest extends KernelTestCase
{
    private MessageBusInterface $commandBus;
    private DrugRepositoryInterface $repository;
    private Connection $connection;
    private string $fixtureDir;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $commandBus = $container->get('command.bus');
        $repository = $container->get(DrugRepositoryInterface::class);
        $connection = $container->get('doctrine.dbal.default_connection');

        \assert($commandBus instanceof MessageBusInterface);
        \assert($repository instanceof DrugRepositoryInterface);
        \assert($connection instanceof Connection);

        $this->commandBus = $commandBus;
        $this->repository = $repository;
        $this->connection = $connection;

        $this->connection->executeStatement('TRUNCATE TABLE drugs');

        $this->fixtureDir = sys_get_temp_dir().'/mediguard-bdpm-test-'.uniqid();
        mkdir($this->fixtureDir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->fixtureDir.'/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->fixtureDir);
    }

    #[Test]
    public function it_imports_drugs_from_tsv_fixtures(): void
    {
        $this->writeDefaultFixtures();

        $this->dispatchImport();

        $warfarine = $this->repository->findByCIS(CISCode::fromString('60001234'));
        self::assertNotNull($warfarine);
        self::assertSame('COUMADINE 5 mg, comprimé sécable', $warfarine->denomination);
        self::assertSame(MarketingStatus::ACTIVE, $warfarine->marketingStatus);
        self::assertCount(1, $warfarine->activeSubstances);
        self::assertSame('warfarine', $warfarine->activeSubstances[0]->name());

        $doliprane = $this->repository->findByCIS(CISCode::fromString('60009012'));
        self::assertNotNull($doliprane);
        self::assertSame('DOLIPRANE 500 mg, comprimé', $doliprane->denomination);

        $trifluc = $this->repository->findByCIS(CISCode::fromString('60005678'));
        self::assertNotNull($trifluc);
        self::assertSame('TRIFLUCAN 200 mg, gélule', $trifluc->denomination);
    }

    #[Test]
    public function it_preserves_utf8_accents_through_iso_8859_15_pipeline(): void
    {
        $this->writeDefaultFixtures();

        $this->dispatchImport();

        $doliprane = $this->repository->findByCIS(CISCode::fromString('60009012'));
        self::assertNotNull($doliprane);

        // Accents doivent etre correctement decodes depuis ISO-8859-15
        self::assertStringContainsString('é', $doliprane->denomination, 'Accent aigu perdu dans le pipeline');
        self::assertStringNotContainsString('Ã', $doliprane->denomination, 'Double-encodage UTF-8 detecte');

        // Verifie aussi en base directement
        $raw = $this->connection->fetchOne(
            'SELECT denomination FROM drugs WHERE cis_code = :cis',
            ['cis' => '60009012'],
        );
        self::assertSame('DOLIPRANE 500 mg, comprimé', $raw);
    }

    #[Test]
    public function it_is_idempotent_on_reimport(): void
    {
        $this->writeDefaultFixtures();

        $this->dispatchImport();
        $this->dispatchImport();

        $count = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM drugs');
        self::assertSame(3, $count);
    }

    #[Test]
    public function it_updates_denomination_when_reimporting_with_changes(): void
    {
        $this->writeDefaultFixtures();
        $this->dispatchImport();

        BdpmFixtureWriter::writeCis($this->fixtureDir.'/CIS_bdpm.txt', [
            ['cis' => '60001234', 'denomination' => 'COUMADINE 5 mg, nouvelle dénomination', 'routes' => 'orale', 'status' => 'Autorisation active'],
        ]);
        BdpmFixtureWriter::writeCompo($this->fixtureDir.'/CIS_COMPO_bdpm.txt', [
            ['cis' => '60001234', 'substance' => 'warfarine', 'dosage' => '5 mg', 'nature' => 'SA'],
        ]);
        $this->dispatchImport();

        $drug = $this->repository->findByCIS(CISCode::fromString('60001234'));
        self::assertNotNull($drug);
        self::assertSame('COUMADINE 5 mg, nouvelle dénomination', $drug->denomination);
    }

    #[Test]
    public function it_searches_by_name_case_insensitive(): void
    {
        $this->writeDefaultFixtures();
        $this->dispatchImport();

        $results = $this->repository->searchByName('doliprane');

        self::assertCount(1, $results);
        self::assertSame('DOLIPRANE 500 mg, comprimé', $results[0]->denomination);
    }

    #[Test]
    public function it_finds_drugs_by_active_substance(): void
    {
        $this->writeDefaultFixtures();
        $this->dispatchImport();

        $results = $this->repository->findBySubstance(ActiveSubstance::fromString('warfarine'));

        self::assertCount(1, $results);
        self::assertSame('COUMADINE 5 mg, comprimé sécable', $results[0]->denomination);
    }

    #[Test]
    public function it_finds_drugs_by_normalized_substance_dci(): void
    {
        // Given — WARFARINE SODIQUE (forme BDPM) + DCI normalisee WARFARINE
        BdpmFixtureWriter::writeCis($this->fixtureDir.'/CIS_bdpm.txt', [
            ['cis' => '63245753', 'denomination' => 'COUMADINE 5 mg', 'routes' => 'orale', 'status' => 'Autorisation active'],
        ]);
        BdpmFixtureWriter::writeCompo($this->fixtureDir.'/CIS_COMPO_bdpm.txt', [
            ['cis' => '63245753', 'substance' => 'WARFARINE SODIQUE', 'dosage' => '5 mg', 'nature' => 'SA'],
        ]);
        $this->dispatchImport();

        // When — recherche par DCI normalisee
        $results = $this->repository->findByNormalizedSubstance(ActiveSubstance::fromString('WARFARINE'));

        // Then — la specialite est trouvee meme si la forme BDPM est WARFARINE SODIQUE
        self::assertCount(1, $results);
        self::assertSame('COUMADINE 5 mg', $results[0]->denomination);

        // Et findBySubstance (forme BDPM exacte) ne match pas avec la DCI simplifiee
        $unnormalized = $this->repository->findBySubstance(ActiveSubstance::fromString('WARFARINE'));
        self::assertCount(0, $unnormalized);
    }

    #[Test]
    public function it_filters_out_therapeutic_fractions(): void
    {
        BdpmFixtureWriter::writeCis($this->fixtureDir.'/CIS_bdpm.txt', [
            ['cis' => '60001234', 'denomination' => 'COUMADINE 5 mg, comprimé sécable', 'routes' => 'orale', 'status' => 'Autorisation active'],
        ]);
        BdpmFixtureWriter::writeCompo($this->fixtureDir.'/CIS_COMPO_bdpm.txt', [
            ['cis' => '60001234', 'substance' => 'warfarine sodique', 'dosage' => '5,4 mg', 'nature' => 'SA'],
            ['cis' => '60001234', 'substance' => 'warfarine',         'dosage' => '5 mg',   'nature' => 'FT'],
        ]);

        $this->dispatchImport();

        $drug = $this->repository->findByCIS(CISCode::fromString('60001234'));
        self::assertNotNull($drug);
        self::assertCount(1, $drug->activeSubstances);
        self::assertSame('warfarine sodique', $drug->activeSubstances[0]->name());
    }

    #[Test]
    public function it_skips_specialties_without_known_marketing_status(): void
    {
        BdpmFixtureWriter::writeCis($this->fixtureDir.'/CIS_bdpm.txt', [
            ['cis' => '60001234', 'denomination' => 'VALIDE', 'routes' => 'orale', 'status' => 'Autorisation active'],
            ['cis' => '60009999', 'denomination' => 'INVALIDE', 'routes' => 'orale', 'status' => 'Statut Inconnu'],
        ]);
        BdpmFixtureWriter::writeCompo($this->fixtureDir.'/CIS_COMPO_bdpm.txt', [
            ['cis' => '60001234', 'substance' => 'warfarine', 'dosage' => '5 mg', 'nature' => 'SA'],
            ['cis' => '60009999', 'substance' => 'autre',     'dosage' => '1 mg', 'nature' => 'SA'],
        ]);

        $this->dispatchImport();

        self::assertNotNull($this->repository->findByCIS(CISCode::fromString('60001234')));
        self::assertNull($this->repository->findByCIS(CISCode::fromString('60009999')));
    }

    private function writeDefaultFixtures(): void
    {
        BdpmFixtureWriter::writeCis($this->fixtureDir.'/CIS_bdpm.txt', [
            ['cis' => '60001234', 'denomination' => 'COUMADINE 5 mg, comprimé sécable', 'routes' => 'orale', 'status' => 'Autorisation active'],
            ['cis' => '60009012', 'denomination' => 'DOLIPRANE 500 mg, comprimé',        'routes' => 'orale', 'status' => 'Autorisation active'],
            ['cis' => '60005678', 'denomination' => 'TRIFLUCAN 200 mg, gélule',          'routes' => 'orale', 'status' => 'Autorisation active'],
        ]);
        BdpmFixtureWriter::writeCompo($this->fixtureDir.'/CIS_COMPO_bdpm.txt', [
            ['cis' => '60001234', 'substance' => 'warfarine',   'dosage' => '5 mg',   'nature' => 'SA'],
            ['cis' => '60009012', 'substance' => 'paracétamol', 'dosage' => '500 mg', 'nature' => 'SA'],
            ['cis' => '60005678', 'substance' => 'fluconazole', 'dosage' => '200 mg', 'nature' => 'SA'],
        ]);
    }

    private function dispatchImport(): void
    {
        $this->commandBus->dispatch(new ImportBDPMDrugsCommand(
            cisFilePath: $this->fixtureDir.'/CIS_bdpm.txt',
            compoFilePath: $this->fixtureDir.'/CIS_COMPO_bdpm.txt',
        ));
    }
}
