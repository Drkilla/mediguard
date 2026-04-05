<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\BDPM;

/**
 * Ecrit des fichiers BDPM de test au format officiel ANSM :
 * TSV, ISO-8859-15, sans header.
 *
 * Les chaines sont fournies en UTF-8 et converties lors de l'ecriture.
 * Cela garantit que le BdpmTsvParser voit exactement ce qu'il verra
 * en production (accents, cedilles, etc.).
 */
final class BdpmFixtureWriter
{
    /**
     * @param list<array{cis: string, denomination: string, routes: string, status: string}> $specialties
     */
    public static function writeCis(string $path, array $specialties): void
    {
        $lines = [];
        foreach ($specialties as $s) {
            $lines[] = implode("\t", [
                $s['cis'],
                $s['denomination'],
                'comprime',          // forme pharmaceutique
                $s['routes'],        // voies (semicolon-separated)
                $s['status'],        // statut AMM
                'Procedure nationale',
                'Commercialisee',
                '01/01/2020',
                'Alerte',
                ' ',
                'LABORATOIRE TEST',
                'Non',
            ]);
        }

        self::writeLatin1($path, implode("\n", $lines)."\n");
    }

    /**
     * @param list<array{cis: string, substance: string, dosage: string, nature: string, numLien?: string}> $components
     */
    public static function writeCompo(string $path, array $components): void
    {
        $lines = [];
        foreach ($components as $c) {
            $lines[] = implode("\t", [
                $c['cis'],
                'comprime',
                '12345',
                $c['substance'],
                $c['dosage'],
                'un comprime',
                $c['nature'],
                $c['numLien'] ?? '1',
            ]);
        }

        self::writeLatin1($path, implode("\n", $lines)."\n");
    }

    private static function writeLatin1(string $path, string $utf8Content): void
    {
        $latin1 = iconv('UTF-8', 'ISO-8859-15//TRANSLIT', $utf8Content);
        if (false === $latin1) {
            throw new \RuntimeException('Conversion UTF-8 -> ISO-8859-15 echouee');
        }

        if (false === file_put_contents($path, $latin1)) {
            throw new \RuntimeException(sprintf('Impossible d\'ecrire le fichier fixture : %s', $path));
        }
    }
}
