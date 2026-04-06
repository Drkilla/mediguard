<?php

declare(strict_types=1);

namespace App\UI\Http\ReadModel;

final readonly class AlertReadModel
{
    public function __construct(
        public string $alertId,
        public string $patientId,
        public string $substanceA,
        public string $substanceB,
        public string $severity,
        public string $clinicalRisk,
        public string $status,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'alertId' => $this->alertId,
            'patientId' => $this->patientId,
            'substanceA' => $this->substanceA,
            'substanceB' => $this->substanceB,
            'severity' => $this->severity,
            'clinicalRisk' => $this->clinicalRisk,
            'status' => $this->status,
        ];
    }
}
