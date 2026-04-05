<?php

declare(strict_types=1);

namespace App\Tests\Unit\SharedKernel\EventSourcing;

use App\SharedKernel\EventSourcing\DomainEvent;

/**
 * Fake DomainEvent pour les tests du SharedKernel EventSourcing.
 * Simule un evenement de domaine minimal.
 */
final class FakeEvent implements DomainEvent
{
    private readonly \DateTimeImmutable $occurredOn;

    public function __construct(
        private readonly string $payload = 'default',
    ) {
        $this->occurredOn = new \DateTimeImmutable();
    }

    public function occurredOn(): \DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'fake_event';
    }

    public function payload(): string
    {
        return $this->payload;
    }

    public function toPayload(): array
    {
        return ['payload' => $this->payload];
    }

    public static function fromPayload(array $payload, \DateTimeImmutable $occurredOn): self
    {
        \assert(\is_string($payload['payload']));

        return new self($payload['payload']);
    }
}
