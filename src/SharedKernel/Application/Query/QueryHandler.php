<?php

declare(strict_types=1);

namespace App\SharedKernel\Application\Query;

/**
 * Marker interface pour les handlers de Query.
 *
 * Auto-tagge par le container pour etre enregistre sur le query.bus.
 * Chaque handler expose une methode __invoke(Query $query) qui retourne un resultat.
 */
interface QueryHandler
{
}
