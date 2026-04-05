<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Messenger;

use App\SharedKernel\Application\Command\CommandHandler;

final class PingCommandHandler implements CommandHandler
{
    /** @var list<string> */
    public array $received = [];

    public function __invoke(PingCommand $command): void
    {
        $this->received[] = $command->message;
    }
}
