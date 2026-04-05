<?php

declare(strict_types=1);

namespace App\Tests\Unit\DrugCatalog\Infrastructure\Import;

use App\DrugCatalog\Domain\Model\DrugInteraction;
use App\DrugCatalog\Domain\Model\Severity;
use App\DrugCatalog\Domain\Model\TherapeuticClassMember;
use App\DrugCatalog\Infrastructure\Import\ThesaurusANSMParser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Fixtures imitant le format reel de pdftotext -layout sur le Thesaurus ANSM :
 *   - colonne gauche (risque clinique) indentee ~20 espaces
 *   - colonne droite (severite + recommandation) apres ~3+ espaces de separation
 *   - les deux colonnes cohabitent sur la meme ligne textuelle.
 */
final class ThesaurusANSMParserTest extends TestCase
{
    private ThesaurusANSMParser $parser;

    protected function setUp(): void
    {
        $this->parser = new ThesaurusANSMParser();
    }

    #[Test]
    public function it_parses_simple_contre_indication_in_two_column_layout(): void
    {
        $text = <<<'TXT'
ANTICOAGULANTS ORAUX
+ FLUCONAZOLE
                    Augmentation de l'effet de l'anticoagulant oral et du   Contre-indication
                    risque hémorragique.                                    Surveiller plus étroitement l'INR.
                                                                            Adaptation de la posologie.
TXT;

        $interactions = iterator_to_array($this->parser->parse($text), false);

        self::assertCount(1, $interactions);
        $interaction = $interactions[0];
        self::assertInstanceOf(DrugInteraction::class, $interaction);
        self::assertSame('ANTICOAGULANTS ORAUX', $interaction->substanceA);
        self::assertSame('FLUCONAZOLE', $interaction->substanceB);
        self::assertSame(Severity::CI, $interaction->severity);
        self::assertStringContainsString('hémorragique', $interaction->clinicalRisk);
        self::assertStringContainsString('INR', $interaction->recommendation);
        self::assertStringContainsString('Adaptation', $interaction->recommendation);
        self::assertNull($interaction->mechanism);
    }

    #[Test]
    public function it_parses_all_four_severity_labels(): void
    {
        $text = <<<'TXT'
AMIODARONE
+ SIMVASTATINE
                    Risque musculaire majoré.                               Association DECONSEILLEE
                                                                            Utiliser une autre statine.
+ DIGOXINE
                    Augmentation de la digoxinémie.                         Précaution d'emploi
                                                                            Contrôle clinique et ECG.
PARACETAMOL
+ ALCOOL
                    Majoration du risque hépatotoxique.                     A prendre en compte
                                                                            Éviter l'alcool régulier.
TXT;

        $interactions = iterator_to_array($this->parser->parse($text), false);

        self::assertCount(3, $interactions);
        self::assertSame('AMIODARONE', $interactions[0]->substanceA);
        self::assertSame('SIMVASTATINE', $interactions[0]->substanceB);
        self::assertSame(Severity::AD, $interactions[0]->severity);

        self::assertSame('AMIODARONE', $interactions[1]->substanceA);
        self::assertSame('DIGOXINE', $interactions[1]->substanceB);
        self::assertSame(Severity::PE, $interactions[1]->severity);

        self::assertSame('PARACETAMOL', $interactions[2]->substanceA);
        self::assertSame('ALCOOL', $interactions[2]->substanceB);
        self::assertSame(Severity::APEC, $interactions[2]->severity);
    }

    #[Test]
    public function it_parses_multi_severity_with_abbreviations_and_keeps_most_severe(): void
    {
        $text = <<<'TXT'
ASPIRINE
+ ANTICOAGULANTS ORAUX
                    Majoration du risque hémorragique selon dosage.         CI - ASDEC - APEC
                                                                            Adapter selon la dose d'aspirine.
TXT;

        $interactions = iterator_to_array($this->parser->parse($text), false);

        self::assertCount(1, $interactions);
        self::assertSame(Severity::CI, $interactions[0]->severity);
    }

    #[Test]
    public function it_parses_asdec_abbreviation_alone(): void
    {
        $text = <<<'TXT'
ASPIRINE
+ METHOTREXATE
                    Majoration du risque hémorragique.                      ASDEC - PE
                                                                            Surveillance renforcée.
TXT;

        $interactions = iterator_to_array($this->parser->parse($text), false);

        self::assertCount(1, $interactions);
        self::assertSame(Severity::AD, $interactions[0]->severity);
    }

    #[Test]
    public function it_skips_voir_aussi_lines(): void
    {
        $text = <<<'TXT'
WARFARINE
 Voir aussi : anticoagulants oraux
+ MICONAZOLE
                    Hémorragies imprévisibles pouvant être graves.          Contre-indication
                                                                            Utiliser un autre antifongique.
TXT;

        $interactions = iterator_to_array($this->parser->parse($text), false);

        self::assertCount(1, $interactions);
        self::assertSame('WARFARINE', $interactions[0]->substanceA);
        self::assertSame('MICONAZOLE', $interactions[0]->substanceB);
        self::assertStringNotContainsString('Voir aussi', $interactions[0]->clinicalRisk);
        self::assertStringNotContainsString('Voir aussi', $interactions[0]->recommendation);
    }

    #[Test]
    public function it_extracts_therapeutic_class_members_under_protagonist_a(): void
    {
        $text = <<<'TXT'
ANTICOAGULANTS ORAUX
 (acenocoumarol, apixaban, dabigatran, fluindione, warfarine)
+ FLUCONAZOLE
                    Augmentation de l'effet anticoagulant.                  Contre-indication
                                                                            Surveiller l'INR.
TXT;

        $items = iterator_to_array($this->parser->parse($text), false);

        $interactions = array_values(array_filter($items, static fn ($i): bool => $i instanceof DrugInteraction));
        $members = array_values(array_filter($items, static fn ($i): bool => $i instanceof TherapeuticClassMember));

        self::assertCount(1, $interactions);
        self::assertSame('ANTICOAGULANTS ORAUX', $interactions[0]->substanceA);
        // les substances parenthetiques ne doivent pas polluer le risque/reco
        self::assertStringNotContainsString('acenocoumarol', $interactions[0]->clinicalRisk);
        self::assertStringNotContainsString('acenocoumarol', $interactions[0]->recommendation);

        self::assertCount(5, $members);
        $substances = array_map(static fn (TherapeuticClassMember $m): string => $m->substance, $members);
        self::assertSame(
            ['ACENOCOUMAROL', 'APIXABAN', 'DABIGATRAN', 'FLUINDIONE', 'WARFARINE'],
            $substances,
        );
        foreach ($members as $m) {
            self::assertSame('ANTICOAGULANTS ORAUX', $m->className);
        }
    }

    #[Test]
    public function it_extracts_members_under_both_protagonists_a_and_b(): void
    {
        $text = <<<'TXT'
ANTIVITAMINES K
 (acenocoumarol, fluindione, warfarine)
+ ANTAGONISTES DES RECEPTEURS DE L'ANGIOTENSINE II
  (candesartan, irbesartan, losartan)
                    Augmentation possible de l'effet anticoagulant.         Precaution d'emploi
                                                                            Controle plus frequent de l'INR.
TXT;

        $items = iterator_to_array($this->parser->parse($text), false);

        $interactions = array_values(array_filter($items, static fn ($i): bool => $i instanceof DrugInteraction));
        $members = array_values(array_filter($items, static fn ($i): bool => $i instanceof TherapeuticClassMember));

        self::assertCount(1, $interactions);
        self::assertSame('ANTIVITAMINES K', $interactions[0]->substanceA);
        self::assertSame("ANTAGONISTES DES RECEPTEURS DE L'ANGIOTENSINE II", $interactions[0]->substanceB);
        self::assertSame(Severity::PE, $interactions[0]->severity);

        self::assertCount(6, $members);

        $avkMembers = array_values(array_filter(
            $members,
            static fn (TherapeuticClassMember $m): bool => 'ANTIVITAMINES K' === $m->className,
        ));
        self::assertCount(3, $avkMembers);
        self::assertSame(
            ['ACENOCOUMAROL', 'FLUINDIONE', 'WARFARINE'],
            array_map(static fn (TherapeuticClassMember $m): string => $m->substance, $avkMembers),
        );

        $ara2Members = array_values(array_filter(
            $members,
            static fn (TherapeuticClassMember $m): bool => "ANTAGONISTES DES RECEPTEURS DE L'ANGIOTENSINE II" === $m->className,
        ));
        self::assertCount(3, $ara2Members);
        self::assertSame(
            ['CANDESARTAN', 'IRBESARTAN', 'LOSARTAN'],
            array_map(static fn (TherapeuticClassMember $m): string => $m->substance, $ara2Members),
        );
    }

    #[Test]
    public function it_handles_multi_line_parenthetical_substance_lists(): void
    {
        $text = <<<'TXT'
ANTIVITAMINES K
 (acenocoumarol, fluindione, phenindione, tioclomarol,
 warfarine)
+ ALLOPURINOL
                    Augmentation du risque hemorragique.                    Precaution d'emploi
                                                                            Controle plus frequent de l'INR.
TXT;

        $items = iterator_to_array($this->parser->parse($text), false);

        $members = array_values(array_filter($items, static fn ($i): bool => $i instanceof TherapeuticClassMember));
        self::assertCount(5, $members);
        self::assertSame(
            ['ACENOCOUMAROL', 'FLUINDIONE', 'PHENINDIONE', 'TIOCLOMAROL', 'WARFARINE'],
            array_map(static fn (TherapeuticClassMember $m): string => $m->substance, $members),
        );
    }

    #[Test]
    public function it_skips_page_numbers_and_header(): void
    {
        $text = <<<'TXT'
THESAURUS DES INTERACTIONS MEDICAMENTEUSES
2
WARFARINE
+ FLUCONAZOLE
                    Augmentation de l'effet anticoagulant.                  Contre-indication
                                                                            Surveiller l'INR.
3
TXT;

        $interactions = iterator_to_array($this->parser->parse($text), false);

        self::assertCount(1, $interactions);
        self::assertSame('WARFARINE', $interactions[0]->substanceA);
    }

    #[Test]
    public function it_handles_multiple_b_protagonists_under_same_a(): void
    {
        $text = <<<'TXT'
FLUCONAZOLE
+ WARFARINE
                    Augmentation de l'effet anticoagulant.                  Contre-indication
                                                                            Utiliser un autre antifongique.
+ SIMVASTATINE
                    Risque musculaire majoré.                               Association DECONSEILLEE
                                                                            Réduire la dose de statine.
TXT;

        $interactions = iterator_to_array($this->parser->parse($text), false);

        self::assertCount(2, $interactions);
        self::assertSame('FLUCONAZOLE', $interactions[0]->substanceA);
        self::assertSame('WARFARINE', $interactions[0]->substanceB);
        self::assertSame(Severity::CI, $interactions[0]->severity);

        self::assertSame('FLUCONAZOLE', $interactions[1]->substanceA);
        self::assertSame('SIMVASTATINE', $interactions[1]->substanceB);
        self::assertSame(Severity::AD, $interactions[1]->severity);
    }

    #[Test]
    public function it_uppercases_and_trims_b_substance(): void
    {
        $text = <<<'TXT'
AMIODARONE
+   simvastatine
                    Risque musculaire.                                      Association DECONSEILLEE
                                                                            Réduire la dose.
TXT;

        $interactions = iterator_to_array($this->parser->parse($text), false);

        self::assertCount(1, $interactions);
        self::assertSame('AMIODARONE', $interactions[0]->substanceA);
        self::assertSame('SIMVASTATINE', $interactions[0]->substanceB);
    }

    #[Test]
    public function it_ignores_indented_subheadings_under_protagonist(): void
    {
        $text = <<<'TXT'
ANTIVITAMINES K
 ANTI-INFECTIEUX ET HEMOSTASE
 De nombreux cas d'augmentation ont été rapportés chez des patients.
 AVK et INR
 Chez un patient traité par AVK, il convient de contrôler l'INR.
+ ALLOPURINOL
                    Augmentation du risque hémorragique.                    Précaution d'emploi
                                                                            Contrôle plus fréquent de l'INR.
TXT;

        $interactions = iterator_to_array($this->parser->parse($text), false);

        self::assertCount(1, $interactions);
        self::assertSame('ANTIVITAMINES K', $interactions[0]->substanceA);
        self::assertSame('ALLOPURINOL', $interactions[0]->substanceB);
    }

    #[Test]
    public function it_handles_voir_aussi_wrapping_across_multiple_lines(): void
    {
        // Cas reel PDF : "Voir aussi : ... substrats du" + wrap → " CYP3A4"
        $text = <<<'TXT'
HALOFANTRINE
 Voir aussi : antiparasitaires susceptibles de donner des torsades de pointes - substrats à risque du
 CYP3A4
+ FLUCONAZOLE
                    Risque majoré de troubles du rythme.                    Association DECONSEILLEE
                                                                            Si possible, interrompre le fluconazole.
TXT;

        $interactions = iterator_to_array($this->parser->parse($text), false);

        self::assertCount(1, $interactions);
        self::assertSame('HALOFANTRINE', $interactions[0]->substanceA);
        self::assertSame('FLUCONAZOLE', $interactions[0]->substanceB);
        self::assertStringNotContainsString('CYP3A4', $interactions[0]->clinicalRisk);
    }

    #[Test]
    public function it_accumulates_multi_line_risk_and_recommendation(): void
    {
        $text = <<<'TXT'
AMIODARONE
+ SIMVASTATINE
                    Risque de rhabdomyolyse par augmentation des            Association DECONSEILLEE
                    concentrations plasmatiques de la statine via           Si association inévitable,
                    inhibition du CYP3A4.                                   limiter la dose à 20 mg/jour.
TXT;

        $interactions = iterator_to_array($this->parser->parse($text), false);

        self::assertCount(1, $interactions);
        self::assertStringContainsString('rhabdomyolyse', $interactions[0]->clinicalRisk);
        self::assertStringContainsString('CYP3A4', $interactions[0]->clinicalRisk);
        self::assertStringContainsString('inévitable', $interactions[0]->recommendation);
        self::assertStringContainsString('20 mg', $interactions[0]->recommendation);
    }
}
