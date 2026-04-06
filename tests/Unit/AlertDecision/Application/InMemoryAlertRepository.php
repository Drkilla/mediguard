<?php

declare(strict_types=1);

namespace App\Tests\Unit\AlertDecision\Application;

use App\AlertDecision\Domain\Model\AlertId;
use App\AlertDecision\Domain\Model\ClinicalAlert;
use App\AlertDecision\Domain\Port\AlertRepositoryInterface;

/**
 * @internal Test double — InMemory repository pour ClinicalAlert
 */
final class InMemoryAlertRepository implements AlertRepositoryInterface
{
    /** @var array<string, ClinicalAlert> */
    private array $alerts = [];

    public function save(ClinicalAlert $alert): void
    {
        $this->alerts[$alert->aggregateId()] = $alert;
    }

    public function ofId(AlertId $alertId): ?ClinicalAlert
    {
        return $this->alerts[$alertId->toString()] ?? null;
    }

    /**
     * @return array<string, ClinicalAlert>
     */
    public function all(): array
    {
        return $this->alerts;
    }
}
