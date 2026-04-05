<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Messenger;

use App\SharedKernel\Application\Command\Command;

final class PingCommand implements Command
{
    public function __construct(public readonly string $message)
    {
    }
}
