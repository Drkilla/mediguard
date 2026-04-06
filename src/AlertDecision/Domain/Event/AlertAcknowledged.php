<?php

declare(strict_types=1);

namespace App\AlertDecision\Domain\Event;

use App\AlertDecision\Domain\Model\AlertId;
use App\SharedKernel\Domain\UserId;
use App\SharedKernel\EventSourcing\DomainEvent;

/**
 * Une alerte clinique a ete prise en compte par un professionnel de sante.
 *
 * Emis par ClinicalAlert::acknowledge() lors du passage PENDING -> ACKNOWLEDGED.
 */
final readonly class AlertAcknowledged implements DomainEvent
{
    public function __construct(
        private AlertId $alertId,
        private UserId $acknowledgedBy,
        private \DateTimeImmutable $occurredOn = new \DateTimeImmutable(),
    ) {
    }

    public function alertId(): AlertId
    {
        return $this->alertId;
    }

    public function acknowledgedBy(): UserId
    {
        return $this->acknowledgedBy;
    }

    public function eventName(): string
    {
        return 'alert_acknowledged';
    }

    public function occurredOn(): \DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function toPayload(): array
    {
        return [
            'alert_id' => $this->alertId->toString(),
            'acknowledged_by' => $this->acknowledgedBy->toString(),
        ];
    }

    public static function fromPayload(array $payload, \DateTimeImmutable $occurredOn): self
    {
        \assert(\is_string($payload['alert_id']));
        \assert(\is_string($payload['acknowledged_by']));

        return new self(
            AlertId::fromString($payload['alert_id']),
            UserId::fromString($payload['acknowledged_by']),
            $occurredOn,
        );
    }
}
