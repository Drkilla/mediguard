<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Messenger;

use App\SharedKernel\Application\Query\QueryHandler;

final class EchoQueryHandler implements QueryHandler
{
    public function __invoke(EchoQuery $query): string
    {
        return strtoupper($query->input);
    }
}
