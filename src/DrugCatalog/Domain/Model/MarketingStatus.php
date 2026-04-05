<?php

declare(strict_types=1);

namespace App\DrugCatalog\Domain\Model;

/**
 * Statut d'autorisation de mise sur le marche d'une specialite (BDPM/ANSM).
 *
 * Valeurs issues du vocabulaire officiel BDPM :
 *   - ACTIVE     : Autorisation active
 *   - ARCHIVED   : Autorisation archivee
 *   - WITHDRAWN  : Autorisation retiree
 *   - SUSPENDED  : Autorisation suspendue
 */
enum MarketingStatus: string
{
    case ACTIVE = 'Autorisation active';
    case ARCHIVED = 'Autorisation archivée';
    case WITHDRAWN = 'Autorisation retirée';
    case SUSPENDED = 'Autorisation suspendue';
}
