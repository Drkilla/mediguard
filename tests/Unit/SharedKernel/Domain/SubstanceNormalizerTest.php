<?php

declare(strict_types=1);

namespace App\Tests\Unit\SharedKernel\Domain;

use App\SharedKernel\Domain\SubstanceNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SubstanceNormalizerTest extends TestCase
{
    #[Test]
    #[DataProvider('accentedSubstances')]
    public function it_strips_diacritics_for_lookup(string $input, string $expected): void
    {
        self::assertSame($expected, SubstanceNormalizer::normalize($input));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function accentedSubstances(): iterable
    {
        yield 'DOMPERIDONE accent' => ['DOMPÉRIDONE', 'DOMPERIDONE'];
        yield 'DOMPERIDONE no accent' => ['DOMPERIDONE', 'DOMPERIDONE'];
        yield 'ACIDE VALPROIQUE' => ['ACIDE VALPROÏQUE', 'ACIDE VALPROIQUE'];
        yield 'ABIRATERONE' => ['ABIRATÉRONE', 'ABIRATERONE'];
        yield 'ACIDE ACETYLS' => ['ACIDE ACÉTYLSALICYLIQUE', 'ACIDE ACETYLSALICYLIQUE'];
        yield 'lowercase input' => ['dompéridone', 'DOMPERIDONE'];
        yield 'trim spaces' => ['  DOMPÉRIDONE  ', 'DOMPERIDONE'];
        yield 'plain ASCII' => ['FLUCONAZOLE', 'FLUCONAZOLE'];
        yield 'CEDILLE' => ['FRANÇAIS', 'FRANCAIS'];
    }

    #[Test]
    public function it_is_idempotent(): void
    {
        $normalized = SubstanceNormalizer::normalize('DOMPÉRIDONE');
        self::assertSame($normalized, SubstanceNormalizer::normalize($normalized));
    }
}
