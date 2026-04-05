<?php

declare(strict_types=1);

namespace App\Tests\Unit\DrugCatalog\Domain\Service;

use App\DrugCatalog\Domain\Service\SubstanceNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires pour SubstanceNormalizer (Drug Catalog Domain Service).
 *
 * Normalise une substance active BDPM (forme saline / hydrate) vers la DCI
 * utilisee par le Thesaurus ANSM des interactions.
 *
 * Strategie hybride :
 *   1. Si une Fraction Therapeutique (FT) liee existe -> on l'utilise (donnee officielle ANSM).
 *   2. Sinon, application de regex de nettoyage (sels + hydrates) en cascade.
 *   3. Sinon (SA deja sous forme DCI) -> inchangee.
 */
final class SubstanceNormalizerTest extends TestCase
{
    #[Test]
    #[DataProvider('normalizationCases')]
    public function it_should_normalize_substance_to_its_dci(
        string $saName,
        ?string $linkedFt,
        string $expected,
    ): void {
        // Given
        $normalizer = new SubstanceNormalizer();

        // When
        $result = $normalizer->normalize($saName, $linkedFt);

        // Then
        self::assertSame($expected, $result);
    }

    /**
     * @return iterable<string, array{string, ?string, string}>
     */
    public static function normalizationCases(): iterable
    {
        // --- Regle 1 : FT officielle ANSM prioritaire ---
        yield 'FT officielle prime sur SA saline' => [
            'CHLORHYDRATE DE METFORMINE',
            'METFORMINE',
            'METFORMINE',
        ];

        yield 'FT officielle prime sur SA forme parenthesee' => [
            'METFORMINE (CHLORHYDRATE DE)',
            'METFORMINE',
            'METFORMINE',
        ];

        // --- Regle 2 : regex fallback sur sels courants ---
        yield 'X SODIQUE (WARFARINE SODIQUE)' => [
            'WARFARINE SODIQUE',
            null,
            'WARFARINE',
        ];

        yield 'CHLORHYDRATE D\'X (apostrophe)' => [
            'CHLORHYDRATE D\'AMIODARONE',
            null,
            'AMIODARONE',
        ];

        yield 'X (CHLORHYDRATE D\') forme parenthesee sans FT' => [
            'AMIODARONE (CHLORHYDRATE D\')',
            null,
            'AMIODARONE',
        ];

        yield 'X CILEXETIL (CANDESARTAN CILEXETIL)' => [
            'CANDESARTAN CILEXETIL',
            null,
            'CANDESARTAN',
        ];

        yield 'DICHLORHYDRATE DE X (precede CHLORHYDRATE)' => [
            'DICHLORHYDRATE DE MEQUITAZINE',
            null,
            'MEQUITAZINE',
        ];

        yield 'X terminal MONOHYDRATE (strip hydrate)' => [
            'PARACETAMOL MONOHYDRATE',
            null,
            'PARACETAMOL',
        ];

        // --- Regle 2bis : cascade sel + hydrate ---
        yield 'cascade X SODIQUE SESQUIHYDRATE (sel puis hydrate)' => [
            'PANTOPRAZOLE SODIQUE SESQUIHYDRATE',
            null,
            'PANTOPRAZOLE',
        ];

        // --- Regle 3 : SA deja sous forme DCI ---
        yield 'SA est deja une DCI (FLUCONAZOLE)' => [
            'FLUCONAZOLE',
            null,
            'FLUCONAZOLE',
        ];

        yield 'SA est deja une DCI (PARACETAMOL)' => [
            'PARACETAMOL',
            null,
            'PARACETAMOL',
        ];
    }

    #[Test]
    public function it_should_trim_whitespace_from_result(): void
    {
        // Given
        $normalizer = new SubstanceNormalizer();

        // When — strip d'un hydrate en fin laisse potentiellement un espace
        $result = $normalizer->normalize('METFORMINE BASE', null);

        // Then
        self::assertSame('METFORMINE', $result);
    }

    #[Test]
    public function it_should_return_sa_unchanged_when_no_rule_applies(): void
    {
        // Given — une SA inconnue qui ne matche aucun pattern reste telle quelle
        $normalizer = new SubstanceNormalizer();

        // When
        $result = $normalizer->normalize('SUBSTANCE INCONNUE XYZ', null);

        // Then
        self::assertSame('SUBSTANCE INCONNUE XYZ', $result);
    }

}
