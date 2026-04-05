<?php

declare(strict_types=1);

namespace App\SharedKernel\Application\Event;

/**
 * Marker interface pour les souscripteurs de DomainEvent.
 *
 * Auto-tagges par le container pour etre enregistres sur l'event.bus (async).
 * Un DomainEvent peut etre ecoute par zero, un, ou plusieurs EventHandler.
 */
interface EventHandler
{
}
