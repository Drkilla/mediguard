<?php

declare(strict_types=1);

namespace App\Tests\Integration\SharedKernel\Messenger;

use App\SharedKernel\Domain\PatientId;
use App\TherapeuticRecord\Domain\Event\TherapeuticRecordCreated;
use App\Tests\Fixtures\Messenger\EchoQuery;
use App\Tests\Fixtures\Messenger\PingCommand;
use App\Tests\Fixtures\Messenger\PingCommandHandler;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class BusConfigurationTest extends KernelTestCase
{
    #[Test]
    public function the_three_cqrs_buses_are_registered(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        self::assertTrue($container->has('command.bus'));
        self::assertTrue($container->has('event.bus'));
        self::assertTrue($container->has('query.bus'));

        self::assertInstanceOf(MessageBusInterface::class, $container->get('command.bus'));
        self::assertInstanceOf(MessageBusInterface::class, $container->get('event.bus'));
        self::assertInstanceOf(MessageBusInterface::class, $container->get('query.bus'));
    }

    #[Test]
    public function command_is_dispatched_synchronously_to_its_handler(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $commandBus = $container->get('command.bus');
        $handler = $container->get(PingCommandHandler::class);

        \assert($commandBus instanceof MessageBusInterface);
        \assert($handler instanceof PingCommandHandler);

        $commandBus->dispatch(new PingCommand('hello'));

        self::assertSame(['hello'], $handler->received);
    }

    #[Test]
    public function domain_event_is_routed_to_async_transport(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $eventBus = $container->get('event.bus');
        $transport = $container->get('messenger.transport.async');

        \assert($eventBus instanceof MessageBusInterface);
        \assert($transport instanceof InMemoryTransport);

        $transport->reset();

        $event = new TherapeuticRecordCreated(PatientId::generate());
        $eventBus->dispatch($event);

        self::assertCount(1, $transport->getSent());
    }

    #[Test]
    public function query_returns_the_handler_result_synchronously(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $queryBus = $container->get('query.bus');
        \assert($queryBus instanceof MessageBusInterface);

        $envelope = $queryBus->dispatch(new EchoQuery('ping'));

        $handled = $envelope->last(\Symfony\Component\Messenger\Stamp\HandledStamp::class);
        self::assertNotNull($handled);
        self::assertSame('PING', $handled->getResult());
    }
}
