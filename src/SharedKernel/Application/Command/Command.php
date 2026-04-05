<?php

declare(strict_types=1);

namespace App\SharedKernel\Application\Command;

/**
 * Marker interface pour toute Commande applicative.
 *
 * Une Commande exprime une intention de mutation d'etat.
 * Elle est dispatchee sur le command.bus (synchrone) et traitee
 * par exactement UN CommandHandler.
 */
interface Command
{
}
