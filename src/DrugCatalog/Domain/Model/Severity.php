<?php

declare(strict_types=1);

namespace App\DrugCatalog\Domain\Model;

/**
 * Niveau de severite d'une interaction medicamenteuse selon le Thesaurus ANSM.
 *
 * Ordre decroissant de gravite :
 *   - CI   : contre-indication (association a proscrire absolument)
 *   - AD   : association deconseillee (a eviter sauf analyse benefice/risque)
 *   - PE   : precaution d'emploi (surveillance clinique ou biologique renforcee)
 *   - APEC : a prendre en compte (risque additionnel a considerer)
 */
enum Severity: string
{
    case CI = 'CI';
    case AD = 'AD';
    case PE = 'PE';
    case APEC = 'APEC';
}
