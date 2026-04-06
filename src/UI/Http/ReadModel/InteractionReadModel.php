<?php

declare(strict_types=1);

namespace App\UI\Http\ReadModel;

final readonly class InteractionReadModel
{
    public function __construct(
        public string $substanceA,
        public string $substanceB,
        public string $severity,
        public string $clinicalRisk,
        public ?string $mechanism,
        public string $recommendation,
        public string $matchType,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'substanceA' => $this->substanceA,
            'substanceB' => $this->substanceB,
            'severity' => $this->severity,
            'clinicalRisk' => $this->clinicalRisk,
            'mechanism' => $this->mechanism,
            'recommendation' => $this->recommendation,
            'matchType' => $this->matchType,
        ];
    }
}
