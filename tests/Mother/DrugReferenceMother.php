<?php

declare(strict_types=1);

namespace App\Tests\Mother;

use App\SharedKernel\Domain\ActiveSubstance;
use App\SharedKernel\Domain\CISCode;
use App\TherapeuticRecord\Domain\Model\DrugReference;

/**
 * Object Mother pour DrugReference.
 *
 * Fournit des references de medicaments reels (BDPM/ANSM)
 * utilises dans les scenarios cliniques de test.
 */
final class DrugReferenceMother
{
    /** Warfarine sodique — anticoagulant AVK */
    public static function warfarine(): DrugReference
    {
        return DrugReference::create(
            CISCode::fromString('60001234'),
            'COUMADINE 5 mg, comprime secable',
            ActiveSubstance::fromString('Warfarine sodique'),
        );
    }

    /** Fluconazole — antifongique azole */
    public static function fluconazole(): DrugReference
    {
        return DrugReference::create(
            CISCode::fromString('60005678'),
            'FLUCONAZOLE 200 mg, gelule',
            ActiveSubstance::fromString('Fluconazole'),
        );
    }

    /** Paracetamol — antalgique palier 1 */
    public static function paracetamol(): DrugReference
    {
        return DrugReference::create(
            CISCode::fromString('60009012'),
            'DOLIPRANE 500 mg, comprime',
            ActiveSubstance::fromString('Paracetamol'),
        );
    }

    /** Metformine — antidiabetique biguanide */
    public static function metformine(): DrugReference
    {
        return DrugReference::create(
            CISCode::fromString('60003456'),
            'GLUCOPHAGE 1000 mg, comprime pellicule',
            ActiveSubstance::fromString('Metformine'),
        );
    }

    /** Amiodarone — anti-arythmique classe III */
    public static function amiodarone(): DrugReference
    {
        return DrugReference::create(
            CISCode::fromString('60007890'),
            'CORDARONE 200 mg, comprime secable',
            ActiveSubstance::fromString('Amiodarone'),
        );
    }
}
