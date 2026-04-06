<?php

declare(strict_types=1);

namespace App\AlertDecision\Domain\Event;

use App\AlertDecision\Domain\Model\AlertId;
use App\SharedKernel\Domain\UserId;
use App\SharedKernel\EventSourcing\DomainEvent;

/**
 * Une alerte clinique a ete resolue par un professionnel de sante.
 *
 * Emis par ClinicalAlert::resolve() — transition terminale du cycle de vie.
 */
final readonly class AlertResolved implements DomainEvent
{
    public function __construct(
        private AlertId $alertId,
        private UserId $resolvedBy,
        private \DateTimeImmutable $occurredOn = new \DateTimeImmutable(),
    ) {
    }

    public function alertId(): AlertId
    {
        return $this->alertId;
    }

    public function resolvedBy(): UserId
    {
        return $this->resolvedBy;
    }

    public function eventName(): string
    {
        return 'alert_resolved';
    }

    public function occurredOn(): \DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function toPayload(): array
    {
        return [
            'alert_id' => $this->alertId->toString(),
            'resolved_by' => $this->resolvedBy->toString(),
        ];
    }

    public static function fromPayload(array $payload, \DateTimeImmutable $occurredOn): self
    {
        \assert(\is_string($payload['alert_id']));
        \assert(\is_string($payload['resolved_by']));

        return new self(
            AlertId::fromString($payload['alert_id']),
            UserId::fromString($payload['resolved_by']),
            $occurredOn,
        );
    }
}
