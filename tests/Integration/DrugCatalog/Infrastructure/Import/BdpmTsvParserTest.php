<?php

declare(strict_types=1);

namespace App\Tests\Integration\DrugCatalog\Infrastructure\Import;

use App\DrugCatalog\Domain\Model\Drug;
use App\DrugCatalog\Domain\Service\SubstanceNormalizer;
use App\DrugCatalog\Infrastructure\Import\BdpmTsvParser;
use App\Tests\Fixtures\BDPM\BdpmFixtureWriter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests d'integration pour BdpmTsvParser avec normalisation des substances actives.
 *
 * Valide que le parser :
 *   - Parse a la fois SA (Substance Active) et FT (Fraction Therapeutique)
 *   - Lie SA -> FT par le couple (CIS, NumLien) pour recuperer la DCI officielle
 *   - Delegue au SubstanceNormalizer pour produire normalizedSubstances
 *   - Preserve l'ordre et la cardinalite entre activeSubstances et normalizedSubstances
 */
final class BdpmTsvParserTest extends TestCase
{
    private string $fixtureDir;
    private BdpmTsvParser $parser;

    protected function setUp(): void
    {
        $this->fixtureDir = sys_get_temp_dir().'/mediguard-parser-test-'.uniqid();
        mkdir($this->fixtureDir);

        $this->parser = new BdpmTsvParser(new SubstanceNormalizer());
    }

    protected function tearDown(): void
    {
        foreach (glob($this->fixtureDir.'/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->fixtureDir);
    }

    #[Test]
    public function it_normalizes_sa_via_linked_ft_when_numlien_matches(): void
    {
        // Given — CHLORHYDRATE DE METFORMINE (SA) + METFORMINE (FT) partagent NumLien=1
        BdpmFixtureWriter::writeCis($this->fixtureDir.'/CIS_bdpm.txt', [
            ['cis' => '60004932', 'denomination' => 'GLUCOPHAGE 1000 mg', 'routes' => 'orale', 'status' => 'Autorisation active'],
        ]);
        BdpmFixtureWriter::writeCompo($this->fixtureDir.'/CIS_COMPO_bdpm.txt', [
            ['cis' => '60004932', 'substance' => 'CHLORHYDRATE DE METFORMINE', 'dosage' => '1000 mg', 'nature' => 'SA', 'numLien' => '1'],
            ['cis' => '60004932', 'substance' => 'METFORMINE',                 'dosage' => '780 mg',  'nature' => 'FT', 'numLien' => '1'],
        ]);

        // When
        $drug = $this->parseFirst();

        // Then
        self::assertCount(1, $drug->activeSubstances);
        self::assertSame('CHLORHYDRATE DE METFORMINE', $drug->activeSubstances[0]->name());

        self::assertCount(1, $drug->normalizedSubstances);
        self::assertSame('METFORMINE', $drug->normalizedSubstances[0]->name());
    }

    #[Test]
    public function it_falls_back_to_regex_when_sa_has_no_linked_ft(): void
    {
        // Given — WARFARINE SODIQUE sans FT : fallback regex (strip SODIQUE)
        BdpmFixtureWriter::writeCis($this->fixtureDir.'/CIS_bdpm.txt', [
            ['cis' => '63245753', 'denomination' => 'COUMADINE 5 mg', 'routes' => 'orale', 'status' => 'Autorisation active'],
        ]);
        BdpmFixtureWriter::writeCompo($this->fixtureDir.'/CIS_COMPO_bdpm.txt', [
            ['cis' => '63245753', 'substance' => 'WARFARINE SODIQUE', 'dosage' => '5 mg', 'nature' => 'SA', 'numLien' => '1'],
        ]);

        // When
        $drug = $this->parseFirst();

        // Then
        self::assertSame('WARFARINE SODIQUE', $drug->activeSubstances[0]->name());
        self::assertSame('WARFARINE', $drug->normalizedSubstances[0]->name());
    }

    #[Test]
    public function it_leaves_sa_unchanged_when_already_a_dci(): void
    {
        // Given — FLUCONAZOLE est deja une DCI, pas de transformation
        BdpmFixtureWriter::writeCis($this->fixtureDir.'/CIS_bdpm.txt', [
            ['cis' => '60012345', 'denomination' => 'TRIFLUCAN 200 mg', 'routes' => 'orale', 'status' => 'Autorisation active'],
        ]);
        BdpmFixtureWriter::writeCompo($this->fixtureDir.'/CIS_COMPO_bdpm.txt', [
            ['cis' => '60012345', 'substance' => 'FLUCONAZOLE', 'dosage' => '200 mg', 'nature' => 'SA', 'numLien' => '1'],
        ]);

        // When
        $drug = $this->parseFirst();

        // Then
        self::assertSame('FLUCONAZOLE', $drug->activeSubstances[0]->name());
        self::assertSame('FLUCONAZOLE', $drug->normalizedSubstances[0]->name());
    }

    #[Test]
    public function it_preserves_order_and_cardinality_for_association_drugs(): void
    {
        // Given — specialite avec 2 substances : une liee a FT (NumLien=1), une avec fallback regex (NumLien=2)
        BdpmFixtureWriter::writeCis($this->fixtureDir.'/CIS_bdpm.txt', [
            ['cis' => '60099999', 'denomination' => 'ASSOCIATION TEST', 'routes' => 'orale', 'status' => 'Autorisation active'],
        ]);
        BdpmFixtureWriter::writeCompo($this->fixtureDir.'/CIS_COMPO_bdpm.txt', [
            ['cis' => '60099999', 'substance' => 'CHLORHYDRATE DE METFORMINE', 'dosage' => '1000 mg', 'nature' => 'SA', 'numLien' => '1'],
            ['cis' => '60099999', 'substance' => 'METFORMINE',                 'dosage' => '780 mg',  'nature' => 'FT', 'numLien' => '1'],
            ['cis' => '60099999', 'substance' => 'WARFARINE SODIQUE',          'dosage' => '5 mg',    'nature' => 'SA', 'numLien' => '2'],
        ]);

        // When
        $drug = $this->parseFirst();

        // Then — meme ordre, meme cardinalite
        self::assertCount(2, $drug->activeSubstances);
        self::assertCount(2, $drug->normalizedSubstances);

        self::assertSame('CHLORHYDRATE DE METFORMINE', $drug->activeSubstances[0]->name());
        self::assertSame('WARFARINE SODIQUE',           $drug->activeSubstances[1]->name());

        self::assertSame('METFORMINE', $drug->normalizedSubstances[0]->name()); // via FT
        self::assertSame('WARFARINE',  $drug->normalizedSubstances[1]->name()); // via regex
    }

    #[Test]
    public function it_does_not_link_ft_when_numlien_differs(): void
    {
        // Given — SA NumLien=1, FT NumLien=2 : pas de liaison -> regex fallback
        BdpmFixtureWriter::writeCis($this->fixtureDir.'/CIS_bdpm.txt', [
            ['cis' => '60088888', 'denomination' => 'TEST NUMLIEN', 'routes' => 'orale', 'status' => 'Autorisation active'],
        ]);
        BdpmFixtureWriter::writeCompo($this->fixtureDir.'/CIS_COMPO_bdpm.txt', [
            ['cis' => '60088888', 'substance' => 'CHLORHYDRATE D\'AMIODARONE', 'dosage' => '200 mg', 'nature' => 'SA', 'numLien' => '1'],
            ['cis' => '60088888', 'substance' => 'PARACETAMOL',                'dosage' => '500 mg', 'nature' => 'FT', 'numLien' => '2'],
        ]);

        // When
        $drug = $this->parseFirst();

        // Then — la FT PARACETAMOL n'est PAS utilisee (NumLien different), regex strip -> AMIODARONE
        self::assertSame('CHLORHYDRATE D\'AMIODARONE', $drug->activeSubstances[0]->name());
        self::assertSame('AMIODARONE', $drug->normalizedSubstances[0]->name());
    }

    private function parseFirst(): Drug
    {
        $drugs = iterator_to_array($this->parser->parse(
            $this->fixtureDir.'/CIS_bdpm.txt',
            $this->fixtureDir.'/CIS_COMPO_bdpm.txt',
        ), false);

        self::assertCount(1, $drugs, 'Expected exactly one drug parsed');
        self::assertInstanceOf(Drug::class, $drugs[0]);

        return $drugs[0];
    }
}
