<?php

declare(strict_types=1);

namespace App\Tests\Integration\InteractionAnalysis;

use App\DrugCatalog\Domain\Model\DrugInteraction;
use App\DrugCatalog\Domain\Model\Severity;
use App\DrugCatalog\Domain\Model\TherapeuticClassMember;
use App\DrugCatalog\Domain\Port\DrugInteractionRepositoryInterface;
use App\DrugCatalog\Domain\Port\TherapeuticClassRepositoryInterface;
use App\InteractionAnalysis\Domain\Model\ActiveTreatments;
use App\InteractionAnalysis\Domain\Model\MatchType;
use App\InteractionAnalysis\Domain\Service\InteractionEngine;
use App\SharedKernel\Domain\PatientId;
use App\Tests\Mother\DrugReferenceMother;
use App\Tests\Mother\PosologyMother;
use App\TherapeuticRecord\Domain\Model\DrugReference;
use App\TherapeuticRecord\Domain\Model\Treatment;
use App\TherapeuticRecord\Domain\Model\TreatmentId;
use App\TherapeuticRecord\Domain\Model\TreatmentStatus;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Test d'integration du moteur d'interactions.
 *
 * Alimente les tables drug_interactions et therapeutic_class_members
 * avec un jeu de donnees minimal extrait du Thesaurus ANSM,
 * puis valide le pipeline complet : ACL → Engine → InteractionReport.
 */
final class ThesaurusInteractionEngineTest extends KernelTestCase
{
    private InteractionEngine $engine;
    private PatientId $patientId;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        /** @var InteractionEngine $engine */
        $engine = $container->get(InteractionEngine::class);
        $this->engine = $engine;
        $this->patientId = PatientId::generate();

        /** @var Connection $connection */
        $connection = $container->get('doctrine.dbal.default_connection');
        $connection->executeStatement('TRUNCATE TABLE drug_interactions RESTART IDENTITY');
        $connection->executeStatement('TRUNCATE TABLE therapeutic_class_members');

        $this->seedInteractions($container->get(DrugInteractionRepositoryInterface::class));
        $this->seedClasses($container->get(TherapeuticClassRepositoryInterface::class));
    }

    /**
     * Cas 1 : Lookup direct substance ↔ substance.
     *
     * FLUCONAZOLE + ABROCITINIB → interaction directe PE.
     */
    #[Test]
    public function it_detects_direct_interaction_fluconazole_abrocitinib(): void
    {
        $fluconazole = $this->treatment(DrugReferenceMother::fluconazole());
        $abrocitinib = $this->treatment(DrugReferenceMother::abrocitinib());

        $existing = ActiveTreatments::empty()
            ->withTreatment($fluconazole, ['FLUCONAZOLE'])
            ->withTreatment($abrocitinib, ['ABROCITINIB']);

        $report = $this->engine->analyzeIncremental($this->patientId, $existing, $abrocitinib);

        self::assertFalse($report->isEmpty());
        self::assertSame(1, $report->count());

        $interaction = $report->detectedInteractions[0];
        self::assertSame(Severity::PE, $interaction->severity);
        self::assertSame(MatchType::DIRECT, $interaction->matchType);
        self::assertNull($interaction->classNameA);
        self::assertNull($interaction->classNameB);
    }

    /**
     * Cas 2 : Lookup via classe.
     *
     * Patient sous WARFARINE, ajout FLUCONAZOLE.
     * WARFARINE ∈ ANTIVITAMINES K → ANTIVITAMINES K + FLUCONAZOLE = PE.
     */
    #[Test]
    public function it_detects_interaction_via_class_warfarine_fluconazole(): void
    {
        $warfarine = $this->treatment(DrugReferenceMother::warfarine());
        $fluconazole = $this->treatment(DrugReferenceMother::fluconazole());

        $existing = ActiveTreatments::empty()
            ->withTreatment($warfarine, ['WARFARINE'])
            ->withTreatment($fluconazole, ['FLUCONAZOLE']);

        $report = $this->engine->analyzeIncremental($this->patientId, $existing, $fluconazole);

        self::assertFalse($report->isEmpty());

        $interaction = $report->detectedInteractions[0];
        self::assertSame(Severity::PE, $interaction->severity);
        // FLUCONAZOLE (new=subA) vs WARFARINE (existing=subB)
        // classesB (WARFARINE) → ANTIVITAMINES K → match FLUCONAZOLE + ANTIVITAMINES K
        self::assertSame(MatchType::VIA_CLASS_B, $interaction->matchType);
        self::assertSame('ANTIVITAMINES K', $interaction->classNameB);
    }

    /**
     * Cas 3 : Lookup via classe (inverse du cas 2).
     *
     * Patient sous FLUCONAZOLE, ajout WARFARINE.
     * WARFARINE (new=subA) ∈ ANTIVITAMINES K → VIA_CLASS_A.
     */
    #[Test]
    public function it_detects_interaction_via_class_inverse(): void
    {
        $fluconazole = $this->treatment(DrugReferenceMother::fluconazole());
        $warfarine = $this->treatment(DrugReferenceMother::warfarine());

        $existing = ActiveTreatments::empty()
            ->withTreatment($fluconazole, ['FLUCONAZOLE'])
            ->withTreatment($warfarine, ['WARFARINE']);

        $report = $this->engine->analyzeIncremental($this->patientId, $existing, $warfarine);

        self::assertFalse($report->isEmpty());

        $interaction = $report->detectedInteractions[0];
        self::assertSame(Severity::PE, $interaction->severity);
        // WARFARINE (new=subA) → classesA = [ANTIVITAMINES K, ...] → match
        self::assertSame(MatchType::VIA_CLASS_A, $interaction->matchType);
        self::assertSame('ANTIVITAMINES K', $interaction->classNameA);
    }

    /**
     * Cas 4 : Aucune interaction.
     *
     * PARACETAMOL + AMOXICILLINE → rapport vide.
     */
    #[Test]
    public function it_returns_empty_report_when_no_interaction(): void
    {
        $paracetamol = $this->treatment(DrugReferenceMother::paracetamol());
        $amoxicilline = $this->treatment(DrugReferenceMother::amoxicilline());

        $existing = ActiveTreatments::empty()
            ->withTreatment($paracetamol, ['PARACETAMOL'])
            ->withTreatment($amoxicilline, ['AMOXICILLINE']);

        $report = $this->engine->analyzeIncremental($this->patientId, $existing, $amoxicilline);

        self::assertTrue($report->isEmpty());
        self::assertSame(0, $report->count());
        self::assertNull($report->maxSeverity());
        self::assertFalse($report->hasCriticalInteraction());
    }

    /**
     * Cas 5 : Patient polymedique — scenario clinique complet.
     *
     * Traitements existants : Warfarine, Amiodarone, Omeprazole, Simvastatine, Paracetamol.
     * Ajout : Fluconazole.
     *
     * Interactions attendues (Fluconazole vs chaque existant) :
     *   - FLUCONAZOLE ↔ WARFARINE (via ANTIVITAMINES K) = PE
     *   - FLUCONAZOLE ↔ AMIODARONE (direct) = PE
     *   - FLUCONAZOLE ↔ SIMVASTATINE (direct) = PE
     *   - FLUCONAZOLE ↔ OMEPRAZOLE = aucune
     *   - FLUCONAZOLE ↔ PARACETAMOL = aucune
     */
    #[Test]
    public function it_handles_polymedicated_patient(): void
    {
        $warfarine = $this->treatment(DrugReferenceMother::warfarine());
        $amiodarone = $this->treatment(DrugReferenceMother::amiodarone());
        $omeprazole = $this->treatment(DrugReferenceMother::omeprazole());
        $simvastatine = $this->treatment(DrugReferenceMother::simvastatine());
        $paracetamol = $this->treatment(DrugReferenceMother::paracetamol());
        $fluconazole = $this->treatment(DrugReferenceMother::fluconazole());

        $existing = ActiveTreatments::empty()
            ->withTreatment($warfarine, ['WARFARINE'])
            ->withTreatment($amiodarone, ['AMIODARONE'])
            ->withTreatment($omeprazole, ['OMEPRAZOLE'])
            ->withTreatment($simvastatine, ['SIMVASTATINE'])
            ->withTreatment($paracetamol, ['PARACETAMOL'])
            ->withTreatment($fluconazole, ['FLUCONAZOLE']);

        $report = $this->engine->analyzeIncremental($this->patientId, $existing, $fluconazole);

        self::assertSame(3, $report->count());
        self::assertSame(Severity::PE, $report->maxSeverity());
        self::assertFalse($report->hasCriticalInteraction());

        $substancePairs = [];
        foreach ($report->detectedInteractions as $i) {
            $pair = [$i->substanceA, $i->substanceB];
            sort($pair);
            $substancePairs[] = implode(' + ', $pair);
        }
        sort($substancePairs);

        self::assertSame([
            'AMIODARONE + FLUCONAZOLE',
            'FLUCONAZOLE + SIMVASTATINE',
            'FLUCONAZOLE + WARFARINE',
        ], $substancePairs);
    }

    /**
     * Cas 6 : Normalisation des accents BDPM ↔ Thesaurus ANSM.
     *
     * La BDPM stocke DOMPÉRIDONE (accent), le Thesaurus DOMPERIDONE (sans accent).
     * Le lookup doit fonctionner malgre le mismatch diacritique.
     * DOMPÉRIDONE + FLUCONAZOLE = CI (contre-indication).
     */
    #[Test]
    public function it_detects_interaction_despite_accent_mismatch_domperidone_fluconazole(): void
    {
        $domperidone = $this->treatment(DrugReferenceMother::domperidone());
        $fluconazole = $this->treatment(DrugReferenceMother::fluconazole());

        // Substance avec accent (comme la BDPM la fournit)
        $existing = ActiveTreatments::empty()
            ->withTreatment($domperidone, ['DOMPÉRIDONE'])
            ->withTreatment($fluconazole, ['FLUCONAZOLE']);

        $report = $this->engine->analyzeIncremental($this->patientId, $existing, $fluconazole);

        self::assertFalse($report->isEmpty());
        self::assertSame(1, $report->count());

        $interaction = $report->detectedInteractions[0];
        self::assertSame(Severity::CI, $interaction->severity);
        self::assertSame(MatchType::DIRECT, $interaction->matchType);
    }

    /**
     * Cas 7 : Deduplication — meme interaction trouvee par deux chemins.
     *
     * analyzeAll entre WARFARINE et FLUCONAZOLE ne remonte qu'une seule interaction,
     * meme si le lookup est tente dans les deux sens (W→F et F→W).
     */
    #[Test]
    public function it_deduplicates_same_interaction_found_from_both_directions(): void
    {
        $warfarine = $this->treatment(DrugReferenceMother::warfarine());
        $fluconazole = $this->treatment(DrugReferenceMother::fluconazole());

        $treatments = ActiveTreatments::empty()
            ->withTreatment($warfarine, ['WARFARINE'])
            ->withTreatment($fluconazole, ['FLUCONAZOLE']);

        $report = $this->engine->analyzeAll($this->patientId, $treatments);

        // Une seule interaction, pas de doublon
        self::assertSame(1, $report->count());
        self::assertSame(Severity::PE, $report->detectedInteractions[0]->severity);
    }

    /**
     * Jeu de donnees minimal : interactions extraites du Thesaurus ANSM.
     */
    private function seedInteractions(DrugInteractionRepositoryInterface $repo): void
    {
        // Direct : ABROCITINIB ↔ FLUCONAZOLE (PE)
        $repo->save(new DrugInteraction(
            null, 'ABROCITINIB', 'FLUCONAZOLE', Severity::PE,
            'Risque de majoration des effets indesirables de l\'abrocitinib par diminution de son metabolisme.',
            null, 'Surveillance clinique et adaptation eventuelle de la posologie de l\'abrocitinib.',
        ));

        // Direct : AMIODARONE ↔ FLUCONAZOLE (PE)
        $repo->save(new DrugInteraction(
            null, 'AMIODARONE', 'FLUCONAZOLE', Severity::PE,
            'Risque de majoration des effets indesirables de l\'amiodarone.',
            null, 'Surveillance clinique et eventuellement electrocardiographique.',
        ));

        // Direct : SIMVASTATINE ↔ FLUCONAZOLE (PE)
        $repo->save(new DrugInteraction(
            null, 'SIMVASTATINE', 'FLUCONAZOLE', Severity::PE,
            'Risque majore d\'effets indesirables concentration-dependants (rhabdomyolyse).',
            null, 'Ne pas depasser 20 mg/j de simvastatine ou utiliser une autre statine.',
        ));

        // Direct : DOMPERIDONE ↔ FLUCONAZOLE (CI) — sans accent dans le Thesaurus
        $repo->save(new DrugInteraction(
            null, 'DOMPERIDONE', 'FLUCONAZOLE', Severity::CI,
            'Risque majore de troubles du rythme ventriculaire, notamment de torsades de pointes.',
            null, 'Contre-indication.',
        ));

        // Via classe : ANTIVITAMINES K ↔ FLUCONAZOLE (PE)
        $repo->save(new DrugInteraction(
            null, 'ANTIVITAMINES K', 'FLUCONAZOLE', Severity::PE,
            'Augmentation de l\'effet anticoagulant et du risque hemorragique.',
            null, 'Controle plus frequent de l\'INR. Adaptation eventuelle de la posologie de l\'AVK.',
        ));

        // Via classe : ANTIVITAMINES K ↔ AMIODARONE (PE) — pour analyzeAll polymedique
        $repo->save(new DrugInteraction(
            null, 'ANTIVITAMINES K', 'AMIODARONE', Severity::PE,
            'Augmentation de l\'effet anticoagulant et du risque hemorragique.',
            null, 'Controle plus frequent de l\'INR. Adaptation eventuelle de la posologie de l\'AVK.',
        ));
    }

    /**
     * Jeu de donnees minimal : classes therapeutiques.
     */
    private function seedClasses(TherapeuticClassRepositoryInterface $repo): void
    {
        $repo->save(new TherapeuticClassMember('ANTIVITAMINES K', 'WARFARINE'));
        $repo->save(new TherapeuticClassMember('ANTICOAGULANTS ORAUX', 'WARFARINE'));
    }

    private function treatment(DrugReference $drug): Treatment
    {
        return new Treatment(
            TreatmentId::generate(),
            $drug,
            PosologyMother::standard(),
            TreatmentStatus::Active,
        );
    }
}
