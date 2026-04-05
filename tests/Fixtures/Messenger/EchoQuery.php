<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Messenger;

use App\SharedKernel\Application\Query\Query;

final class EchoQuery implements Query
{
    public function __construct(public readonly string $input)
    {
    }
}
