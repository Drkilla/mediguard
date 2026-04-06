<?php

declare(strict_types=1);

namespace App\AlertDecision\Domain\Port;

use App\AlertDecision\Domain\Model\AlertId;
use App\AlertDecision\Domain\Model\ClinicalAlert;

/**
 * Port de persistance pour l'agregat ClinicalAlert.
 *
 * L'implementation dans la couche Infrastructure sera responsable
 * de la serialisation/deserialisation des events dans l'Event Store.
 */
interface AlertRepositoryInterface
{
    public function save(ClinicalAlert $alert): void;

    public function ofId(AlertId $alertId): ?ClinicalAlert;
}
