<?php

declare(strict_types=1);

namespace App\UI\Http\ReadModel;

final readonly class DrugSearchResult
{
    /**
     * @param list<string> $activeSubstances
     */
    public function __construct(
        public string $cisCode,
        public string $denomination,
        public array $activeSubstances,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'cisCode' => $this->cisCode,
            'denomination' => $this->denomination,
            'activeSubstances' => $this->activeSubstances,
        ];
    }
}
