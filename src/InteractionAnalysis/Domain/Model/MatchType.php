<?php

declare(strict_types=1);

namespace App\InteractionAnalysis\Domain\Model;

/**
 * Type de correspondance ayant permis de detecter une interaction.
 *
 * - DIRECT          : lookup substance ↔ substance
 * - VIA_CLASS_A     : substanceA appartient a une classe, interaction classe ↔ substanceB
 * - VIA_CLASS_B     : substanceB appartient a une classe, interaction substanceA ↔ classe
 * - VIA_BOTH_CLASSES : les deux substances passent par leurs classes respectives
 */
enum MatchType: string
{
    case DIRECT = 'DIRECT';
    case VIA_CLASS_A = 'VIA_CLASS_A';
    case VIA_CLASS_B = 'VIA_CLASS_B';
    case VIA_BOTH_CLASSES = 'VIA_BOTH_CLASSES';
}
