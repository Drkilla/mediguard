<?php

declare(strict_types=1);

namespace App\SharedKernel\Application\Command;

/**
 * Marker interface pour les handlers de Commande.
 *
 * Auto-tagge par le container pour etre enregistre sur le command.bus.
 * Chaque handler doit exposer une methode __invoke(Command $command).
 */
interface CommandHandler
{
}
