<?php

declare(strict_types=1);

namespace App\SharedKernel\Infrastructure\EventSourcing;

use App\SharedKernel\EventSourcing\ConcurrencyException;
use App\SharedKernel\EventSourcing\DomainEvent;
use App\SharedKernel\EventSourcing\EventStore;
use App\SharedKernel\EventSourcing\EventStream;
use Doctrine\DBAL\Connection;

/**
 * Event Store persiste sur PostgreSQL.
 *
 * Table `event_store` append-only avec concurrence optimiste
 * garantie par l'index unique (aggregate_id, event_version).
 */
final class PostgresEventStore implements EventStore
{
    private const TABLE = 'event_store';

    public function __construct(
        private readonly Connection $connection,
        private readonly DomainEventSerializer $serializer,
    ) {
    }

    public function append(
        string $aggregateId,
        string $aggregateType,
        EventStream $events,
        int $expectedVersion,
    ): void {
        $this->connection->beginTransaction();

        try {
            $currentVersion = $this->currentVersion($aggregateId, $aggregateType);

            if ($currentVersion !== $expectedVersion) {
                throw ConcurrencyException::versionMismatch(
                    $aggregateId,
                    $expectedVersion,
                    $currentVersion,
                );
            }

            $nextVersion = $currentVersion + 1;

            foreach ($events as $event) {
                $this->insertEvent($aggregateId, $aggregateType, $event, $nextVersion);
                ++$nextVersion;
            }

            $this->connection->commit();
        } catch (\Throwable $e) {
            $this->connection->rollBack();

            throw $e;
        }
    }

    public function load(string $aggregateId, string $aggregateType): EventStream
    {
        /** @var list<array{event_name: string, event_payload: string, occurred_on: string}> $rows */
        $rows = $this->connection
            ->executeQuery(
                sprintf(
                    'SELECT event_name, event_payload, occurred_on FROM %s '
                    . 'WHERE aggregate_id = :aggregate_id AND aggregate_type = :aggregate_type '
                    . 'ORDER BY event_version ASC',
                    self::TABLE,
                ),
                [
                    'aggregate_id' => $aggregateId,
                    'aggregate_type' => $aggregateType,
                ],
            )
            ->fetchAllAssociative();

        $events = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $payload */
            $payload = json_decode($row['event_payload'], true, 512, JSON_THROW_ON_ERROR);

            $events[] = $this->serializer->deserialize(
                $row['event_name'],
                $payload,
                new \DateTimeImmutable($row['occurred_on']),
            );
        }

        return new EventStream($events);
    }

    private function currentVersion(string $aggregateId, string $aggregateType): int
    {
        /** @var int|false $maxVersion */
        $maxVersion = $this->connection
            ->executeQuery(
                sprintf(
                    'SELECT MAX(event_version) FROM %s WHERE aggregate_id = :aggregate_id AND aggregate_type = :aggregate_type',
                    self::TABLE,
                ),
                [
                    'aggregate_id' => $aggregateId,
                    'aggregate_type' => $aggregateType,
                ],
            )
            ->fetchOne();

        return (int) ($maxVersion ?: 0);
    }

    private function insertEvent(
        string $aggregateId,
        string $aggregateType,
        DomainEvent $event,
        int $version,
    ): void {
        $this->connection->insert(self::TABLE, [
            'aggregate_id' => $aggregateId,
            'aggregate_type' => $aggregateType,
            'event_name' => $event->eventName(),
            'event_payload' => json_encode(
                $this->serializer->serialize($event),
                JSON_THROW_ON_ERROR,
            ),
            'event_version' => $version,
            'occurred_on' => $event->occurredOn()->format('Y-m-d H:i:s.uP'),
        ]);
    }
}
