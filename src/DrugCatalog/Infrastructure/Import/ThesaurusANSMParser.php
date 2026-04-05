<?php

declare(strict_types=1);

namespace App\DrugCatalog\Infrastructure\Import;

use App\DrugCatalog\Domain\Model\DrugInteraction;
use App\DrugCatalog\Domain\Model\Severity;
use App\DrugCatalog\Domain\Model\TherapeuticClassMember;

/**
 * Parser du Thesaurus ANSM des interactions medicamenteuses.
 *
 * Entree : texte pre-extrait depuis le PDF officiel via `pdftotext -layout`.
 * Sortie : Generator<DrugInteraction>.
 *
 * Format reel du PDF (mode -layout, 2 colonnes) :
 *
 *   PROTAGONISTE_A
 *   + PROTAGONISTE_B
 *                    [risque gauche col.]           [severite droite col.]
 *                    [risque gauche col. cont.]     [recommandation droite col. ligne 1]
 *                                                   [recommandation droite col. ligne 2]
 *
 * Les deux colonnes cohabitent sur la meme ligne textuelle, separees par
 * au moins 3 espaces. La severite est toujours sur la 1ere ligne droite du bloc.
 *
 * Severites supportees :
 *   - labels complets : "Contre-indication", "Association DECONSEILLEE",
 *     "Precaution d'emploi", "A prendre en compte"
 *   - abreviations (multi-severite) : CI, ASDEC, PE, APEC
 *
 * Edge cases :
 * - severite multi-niveaux (ex. "CI - ASDEC - APEC") : on retient la plus severe
 * - listes parenthetiques "(subst1, subst2)" sous un protagoniste (A ou B) :
 *   extraites en TherapeuticClassMember (classe = protagoniste, substance = item)
 * - lignes "Voir aussi : ..." : ignorees (mode skip jusqu'au prochain "+")
 * - header "THESAURUS..." et numeros de page isoles : ignores
 */
final readonly class ThesaurusANSMParser
{
    /** Seuil de colonne : une ligne avec un seul chunk et une indentation > ce seuil
     *  est consideree comme continuation de la colonne droite (recommandation). */
    private const int RIGHT_COLUMN_THRESHOLD = 55;

    /** @var array<string, string> labels textuels (normalises lowercase) */
    private const array SEVERITY_LABELS = [
        'contre-indication' => 'CI',
        'contre indication' => 'CI',
        'association deconseillee' => 'AD',
        'association déconseillée' => 'AD',
        "précaution d'emploi" => 'PE',
        "precaution d'emploi" => 'PE',
        'a prendre en compte' => 'APEC',
        'à prendre en compte' => 'APEC',
    ];

    /** @var array<string, string> abreviations (usees en multi-severite) */
    private const array SEVERITY_ABBREVIATIONS = [
        'ci' => 'CI',
        'asdec' => 'AD',
        'pe' => 'PE',
        'apec' => 'APEC',
    ];

    /** @var array<string, int> ordre de gravite decroissant */
    private const array SEVERITY_ORDER = [
        'CI' => 0,
        'AD' => 1,
        'PE' => 2,
        'APEC' => 3,
    ];

    /**
     * @return \Generator<int, DrugInteraction|TherapeuticClassMember>
     */
    public function parse(string $text): \Generator
    {
        $lines = preg_split('/\r\n|\r|\n/u', $text);
        if (false === $lines) {
            return;
        }

        $currentA = null;
        $currentB = null;
        /** @var list<string> $riskParts */
        $riskParts = [];
        /** @var list<string> $recoParts */
        $recoParts = [];
        $severity = null;
        $inCrossRef = false;
        $inBlock = false; // true quand on est entre "+ B" et la prochaine interaction
        // Classe therapeutique courante (A ou B) pour laquelle une liste parenthetique
        // de substances peut etre consommee. Remise a null quand on entre dans le
        // contenu colonnaire du bloc d'interaction.
        $pendingClassName = null;
        $parenBuffer = '';
        $inParen = false;

        $count = \count($lines);
        for ($i = 0; $i < $count; ++$i) {
            $raw = $lines[$i];
            $trimmed = trim($raw);

            if ('' === $trimmed) {
                continue;
            }
            if (1 === preg_match('/^\d+$/', $trimmed)) {
                continue;
            }
            if (false !== stripos($trimmed, 'THESAURUS')) {
                continue;
            }

            // Mode cross-ref (Voir aussi) : skip jusqu'a "+" ou nouveau protagoniste
            if (str_starts_with($trimmed, 'Voir aussi')) {
                $inCrossRef = true;
                continue;
            }
            if ($inCrossRef) {
                // Les "Voir aussi : ..." peuvent wrapper sur plusieurs lignes, y compris
                // avec des references en majuscules (ex. "substrats du CYP3A4" → wrap → "CYP3A4").
                // Seule une ligne "+" signale la sortie du mode cross-ref.
                if (str_starts_with($trimmed, '+')) {
                    $inCrossRef = false;
                } else {
                    continue;
                }
            }

            // "+ B" : nouveau protagoniste B
            if (str_starts_with($trimmed, '+')) {
                // Yield l'interaction precedente si complete
                if ($inBlock && null !== $currentA && null !== $currentB && null !== $severity) {
                    yield self::makeInteraction($currentA, $currentB, $severity, $riskParts, $recoParts);
                }
                if (null === $currentA) {
                    continue; // "+" orphelin
                }
                $currentB = mb_strtoupper(trim(substr($trimmed, 1)), 'UTF-8');
                $riskParts = [];
                $recoParts = [];
                $severity = null;
                $inBlock = true;
                $pendingClassName = $currentB;
                $parenBuffer = '';
                $inParen = false;
                continue;
            }

            // Nouveau protagoniste A : ALL CAPS non indente, suivi (tot ou tard) par un "+"
            if (self::isAllCapsProtagonist($trimmed, $raw) && self::isFollowedByPlus($lines, $i)) {
                if ($inBlock && null !== $currentA && null !== $currentB && null !== $severity) {
                    yield self::makeInteraction($currentA, $currentB, $severity, $riskParts, $recoParts);
                }
                $currentA = mb_strtoupper($trimmed, 'UTF-8');
                $currentB = null;
                $riskParts = [];
                $recoParts = [];
                $severity = null;
                $inBlock = false;
                $pendingClassName = $currentA;
                $parenBuffer = '';
                $inParen = false;
                continue;
            }

            // Extraction des listes parenthetiques de substances (multi-lignes).
            // Se declenche uniquement si une classe therapeutique (A ou B) vient
            // d'etre declaree et qu'aucun contenu colonnaire n'a encore ete lu.
            if ($inParen) {
                $parenBuffer .= ' '.$trimmed;
                if (str_contains($trimmed, ')')) {
                    if (null !== $pendingClassName) {
                        yield from self::extractMembers($pendingClassName, $parenBuffer);
                    }
                    $parenBuffer = '';
                    $inParen = false;
                }
                continue;
            }
            if (null !== $pendingClassName && str_starts_with($trimmed, '(')) {
                if (str_contains($trimmed, ')')) {
                    yield from self::extractMembers($pendingClassName, $trimmed);
                } else {
                    $parenBuffer = $trimmed;
                    $inParen = true;
                }
                continue;
            }

            // Hors d'un bloc d'interaction, on ignore tout autre contenu
            if (!$inBlock) {
                continue;
            }

            // Premiere ligne de contenu colonnaire : plus de parenthetique attendu
            $pendingClassName = null;

            // Analyse colonnaire de la ligne
            $this->processBlockLine($raw, $riskParts, $recoParts, $severity);
        }

        // Yield final
        if ($inBlock && null !== $currentA && null !== $currentB && null !== $severity) {
            yield self::makeInteraction($currentA, $currentB, $severity, $riskParts, $recoParts);
        }
    }

    /**
     * @param list<string> $riskParts
     * @param list<string> $recoParts
     */
    private function processBlockLine(string $raw, array &$riskParts, array &$recoParts, ?string &$severity): void
    {
        $line = rtrim($raw);
        // Indentation = nombre d'espaces avant le premier caractere non-espace
        $leading = \strlen($line) - \strlen(ltrim($line));

        $chunks = preg_split('/ {3,}/', trim($line)) ?: [];
        $chunks = array_values(array_filter(array_map('trim', $chunks), static fn (string $c): bool => '' !== $c));

        if ([] === $chunks) {
            return;
        }

        if (\count($chunks) >= 2) {
            // Ligne bi-colonne : gauche = risque, droite = severite (si pas encore) puis reco
            $left = $chunks[0];
            $right = trim(implode(' ', \array_slice($chunks, 1)));

            $riskParts[] = $left;

            if (null === $severity) {
                $detected = self::detectSeverity($right);
                if (null !== $detected) {
                    $severity = $detected->value;

                    return;
                }
                // Rare : pas une severite → fallback en reco
                $recoParts[] = $right;
            } else {
                $recoParts[] = $right;
            }

            return;
        }

        // Une seule colonne : decider gauche/droite selon l'indentation
        $text = $chunks[0];

        if ($leading > self::RIGHT_COLUMN_THRESHOLD) {
            // Continuation colonne droite
            if (null === $severity) {
                $detected = self::detectSeverity($text);
                if (null !== $detected) {
                    $severity = $detected->value;

                    return;
                }
                $recoParts[] = $text;
            } else {
                $recoParts[] = $text;
            }
        } else {
            // Continuation colonne gauche
            $riskParts[] = $text;
        }
    }

    private static function isAllCapsProtagonist(string $trimmed, string $raw): bool
    {
        // Un protagoniste A est TOUJOURS strictement en col. 0. Les sous-titres
        // all-caps indentes ("ANTI-INFECTIEUX ET HEMOSTASE") n'en sont pas.
        if ($raw !== ltrim($raw)) {
            return false;
        }
        if (mb_strlen($trimmed, 'UTF-8') < 3) {
            return false;
        }
        if (str_starts_with($trimmed, '+')) {
            return false;
        }
        $letters = preg_replace('/[^\p{L}]/u', '', $trimmed);
        if (null === $letters || '' === $letters) {
            return false;
        }
        if (mb_strlen($letters, 'UTF-8') < 3) {
            return false;
        }

        return mb_strtoupper($letters, 'UTF-8') === $letters;
    }

    /**
     * Lookahead : un nouveau protagoniste A (col. 0 all-caps) est toujours suivi,
     * apres son contenu descriptif (parenthetiques, Voir aussi, sous-titres, texte
     * explicatif), par une ligne "+ B". On renvoie true si on trouve un "+" avant
     * qu'un autre candidat protagoniste (col. 0 all-caps) n'apparaisse.
     *
     * @param list<string> $lines
     */
    private static function isFollowedByPlus(array $lines, int $i): bool
    {
        $count = \count($lines);
        for ($j = $i + 1; $j < $count; ++$j) {
            $raw = $lines[$j];
            $t = trim($raw);
            if ('' === $t) {
                continue;
            }
            if (str_starts_with($t, '+')) {
                return true;
            }
            // Un autre candidat protagoniste col 0 avant un "+" → ce A n'aura pas son "+"
            if ($raw === ltrim($raw) && self::isAllCapsLine($t)) {
                return false;
            }
        }

        return false;
    }

    private static function isAllCapsLine(string $trimmed): bool
    {
        if (mb_strlen($trimmed, 'UTF-8') < 3) {
            return false;
        }
        if (str_starts_with($trimmed, '+') || str_starts_with($trimmed, '(')) {
            return false;
        }
        if (false !== stripos($trimmed, 'THESAURUS')) {
            return false;
        }
        if (str_starts_with($trimmed, 'Voir aussi')) {
            return false;
        }
        $letters = preg_replace('/[^\p{L}]/u', '', $trimmed);
        if (null === $letters || '' === $letters) {
            return false;
        }
        if (mb_strlen($letters, 'UTF-8') < 3) {
            return false;
        }

        return mb_strtoupper($letters, 'UTF-8') === $letters;
    }

    private static function detectSeverity(string $line): ?Severity
    {
        // Une "ligne de severite" est composee d'un ou plusieurs labels/abreviations
        // separes par " - " ou " – " (espaces obligatoires pour ne pas confondre
        // avec le tiret interne de "Contre-indication").
        $parts = preg_split('/\s+[-–]\s+/u', trim($line));
        if (false === $parts || [] === $parts) {
            return null;
        }

        $found = [];
        foreach ($parts as $part) {
            $normalized = self::normalizeLabel($part);
            if (isset(self::SEVERITY_LABELS[$normalized])) {
                $found[] = self::SEVERITY_LABELS[$normalized];
                continue;
            }
            if (isset(self::SEVERITY_ABBREVIATIONS[$normalized])) {
                $found[] = self::SEVERITY_ABBREVIATIONS[$normalized];
                continue;
            }

            return null;
        }

        usort($found, static fn (string $a, string $b): int => self::SEVERITY_ORDER[$a] <=> self::SEVERITY_ORDER[$b]);

        return Severity::from($found[0]);
    }

    private static function normalizeLabel(string $part): string
    {
        $part = str_replace(["\u{2019}", "\u{2018}"], "'", $part);
        $part = preg_replace('/\s+/u', ' ', $part) ?? $part;

        return mb_strtolower(trim($part), 'UTF-8');
    }

    /**
     * Extrait les substances d'une liste parenthetique "(sub1, sub2, ...)".
     * Les parentheses exterieures sont stripees, puis split sur virgule top-level
     * (pas de gestion des parentheses imbriquees — cas rare dans le Thesaurus).
     *
     * @return \Generator<int, TherapeuticClassMember>
     */
    private static function extractMembers(string $className, string $parenContent): \Generator
    {
        $inner = trim($parenContent);
        if (str_starts_with($inner, '(')) {
            $inner = substr($inner, 1);
        }
        if (str_ends_with($inner, ')')) {
            $inner = substr($inner, 0, -1);
        }

        foreach (explode(',', $inner) as $part) {
            $normalized = mb_strtoupper(trim($part), 'UTF-8');
            if ('' === $normalized) {
                continue;
            }
            yield new TherapeuticClassMember($className, $normalized);
        }
    }

    /**
     * @param list<string> $riskParts
     * @param list<string> $recoParts
     */
    private static function makeInteraction(
        string $substanceA,
        string $substanceB,
        string $severityValue,
        array $riskParts,
        array $recoParts,
    ): DrugInteraction {
        return new DrugInteraction(
            id: null,
            substanceA: $substanceA,
            substanceB: $substanceB,
            severity: Severity::from($severityValue),
            clinicalRisk: trim(implode(' ', $riskParts)),
            mechanism: null,
            recommendation: trim(implode(' ', $recoParts)),
        );
    }
}
