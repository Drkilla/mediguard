<?php

declare(strict_types=1);

namespace App\UI\Http\ReadModel;

final readonly class TreatmentReadModel
{
    /**
     * @param list<string> $activeSubstances
     */
    public function __construct(
        public string $treatmentId,
        public string $cisCode,
        public string $denomination,
        public array $activeSubstances,
        public string $dose,
        public string $frequency,
        public string $route,
        public string $status,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'treatmentId' => $this->treatmentId,
            'cisCode' => $this->cisCode,
            'denomination' => $this->denomination,
            'activeSubstances' => $this->activeSubstances,
            'dose' => $this->dose,
            'frequency' => $this->frequency,
            'route' => $this->route,
            'status' => $this->status,
        ];
    }
}
