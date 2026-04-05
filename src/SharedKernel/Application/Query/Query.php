<?php

declare(strict_types=1);

namespace App\SharedKernel\Application\Query;

/**
 * Marker interface pour toute Requete applicative (read-side).
 *
 * Une Query exprime une lecture sans effet de bord.
 * Dispatchee sur le query.bus (synchrone) et traitee par
 * exactement UN QueryHandler qui retourne le resultat.
 */
interface Query
{
}
