<?php

declare(strict_types=1);

namespace App\AlertDecision\Domain\Event;

use App\AlertDecision\Domain\Model\AlertId;
use App\SharedKernel\Domain\UserId;
use App\SharedKernel\EventSourcing\DomainEvent;

/**
 * Une alerte clinique a ete surchargee (override) par un professionnel de sante
 * avec une justification clinique detaillee.
 *
 * Emis par ClinicalAlert::override() lors du passage PENDING|ACKNOWLEDGED -> OVERRIDDEN.
 */
final readonly class AlertOverridden implements DomainEvent
{
    public function __construct(
        private AlertId $alertId,
        private UserId $overriddenBy,
        private string $justification,
        private \DateTimeImmutable $occurredOn = new \DateTimeImmutable(),
    ) {
    }

    public function alertId(): AlertId
    {
        return $this->alertId;
    }

    public function overriddenBy(): UserId
    {
        return $this->overriddenBy;
    }

    public function justification(): string
    {
        return $this->justification;
    }

    public function eventName(): string
    {
        return 'alert_overridden';
    }

    public function occurredOn(): \DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function toPayload(): array
    {
        return [
            'alert_id' => $this->alertId->toString(),
            'overridden_by' => $this->overriddenBy->toString(),
            'justification' => $this->justification,
        ];
    }

    public static function fromPayload(array $payload, \DateTimeImmutable $occurredOn): self
    {
        \assert(\is_string($payload['alert_id']));
        \assert(\is_string($payload['overridden_by']));
        \assert(\is_string($payload['justification']));

        return new self(
            AlertId::fromString($payload['alert_id']),
            UserId::fromString($payload['overridden_by']),
            $payload['justification'],
            $occurredOn,
        );
    }
}
