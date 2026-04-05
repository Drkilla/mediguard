<?php

declare(strict_types=1);

namespace App\Tests\Mother;

use App\TherapeuticRecord\Domain\Model\Posology;

/**
 * Object Mother pour Posology.
 *
 * Fournit des posologies realistes correspondant aux medicaments
 * utilises dans les scenarios cliniques de test.
 */
final class PosologyMother
{
    /** Posologie standard generique — 500mg, 3 fois par jour, voie orale */
    public static function standard(): Posology
    {
        return Posology::create('500mg', '3 fois par jour', 'orale');
    }

    /** Posologie Warfarine — 5mg, 1 fois par jour, voie orale */
    public static function warfarine(): Posology
    {
        return Posology::create('5mg', '1 fois par jour', 'orale');
    }

    /** Posologie Fluconazole — 200mg, 1 fois par jour, voie orale */
    public static function fluconazole(): Posology
    {
        return Posology::create('200mg', '1 fois par jour', 'orale');
    }

    /** Posologie Paracetamol — 1000mg, 3 fois par jour, voie orale */
    public static function paracetamol(): Posology
    {
        return Posology::create('1000mg', '3 fois par jour', 'orale');
    }

    /** Posologie Warfarine augmentee — 7.5mg, 1 fois par jour, voie orale (augmentation dose AVK suite INR trop bas) */
    public static function warfarineAugmentee(): Posology
    {
        return Posology::create('7.5mg', '1 fois par jour', 'orale');
    }
}
