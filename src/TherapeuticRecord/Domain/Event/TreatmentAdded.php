<?php

declare(strict_types=1);

namespace App\TherapeuticRecord\Domain\Event;

use App\SharedKernel\Domain\ActiveSubstance;
use App\SharedKernel\Domain\CISCode;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\EventSourcing\DomainEvent;
use App\TherapeuticRecord\Domain\Model\DrugReference;
use App\TherapeuticRecord\Domain\Model\Posology;
use App\TherapeuticRecord\Domain\Model\TreatmentId;

/**
 * Un traitement a ete ajoute au bilan therapeutique du patient.
 *
 * Emis par PatientTherapeuticRecord::addTreatment() lorsqu'un nouveau
 * medicament est ajoute au bilan sans violation d'invariant (pas de doublon).
 *
 * Cet evenement declenche en aval l'analyse d'interactions medicamenteuses
 * par le Bounded Context Interaction Analysis.
 */
final readonly class TreatmentAdded implements DomainEvent
{
    public function __construct(
        private PatientId $patientId,
        private TreatmentId $treatmentId,
        private DrugReference $drugReference,
        private Posology $posology,
        private \DateTimeImmutable $occurredOn = new \DateTimeImmutable(),
    ) {
    }

    public function patientId(): PatientId
    {
        return $this->patientId;
    }

    public function treatmentId(): TreatmentId
    {
        return $this->treatmentId;
    }

    public function drugReference(): DrugReference
    {
        return $this->drugReference;
    }

    public function posology(): Posology
    {
        return $this->posology;
    }

    public function eventName(): string
    {
        return 'treatment_added';
    }

    public function occurredOn(): \DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function toPayload(): array
    {
        return [
            'patient_id' => $this->patientId->toString(),
            'treatment_id' => $this->treatmentId->toString(),
            'drug_reference' => [
                'cis_code' => $this->drugReference->cisCode()->toString(),
                'denomination' => $this->drugReference->denomination(),
                'active_substances' => array_map(
                    static fn (ActiveSubstance $s): string => $s->name(),
                    $this->drugReference->activeSubstances(),
                ),
            ],
            'posology' => [
                'dose' => $this->posology->dose(),
                'frequency' => $this->posology->frequency(),
                'route' => $this->posology->route(),
            ],
        ];
    }

    public static function fromPayload(array $payload, \DateTimeImmutable $occurredOn): self
    {
        \assert(\is_string($payload['patient_id']));
        \assert(\is_string($payload['treatment_id']));
        \assert(\is_array($payload['drug_reference']));
        \assert(\is_array($payload['posology']));

        $drugRef = $payload['drug_reference'];
        \assert(\is_string($drugRef['cis_code']));
        \assert(\is_string($drugRef['denomination']));
        \assert(\is_array($drugRef['active_substances']));

        $posology = $payload['posology'];
        \assert(\is_string($posology['dose']));
        \assert(\is_string($posology['frequency']));
        \assert(\is_string($posology['route']));

        $substances = array_map(
            static function (mixed $name): ActiveSubstance {
                \assert(\is_string($name));

                return ActiveSubstance::fromString($name);
            },
            $drugRef['active_substances'],
        );

        return new self(
            PatientId::fromString($payload['patient_id']),
            TreatmentId::fromString($payload['treatment_id']),
            DrugReference::create(
                CISCode::fromString($drugRef['cis_code']),
                $drugRef['denomination'],
                ...$substances,
            ),
            Posology::create($posology['dose'], $posology['frequency'], $posology['route']),
            $occurredOn,
        );
    }
}
