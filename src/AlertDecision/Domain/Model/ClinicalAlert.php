<?php

declare(strict_types=1);

namespace App\AlertDecision\Domain\Model;

use App\AlertDecision\Domain\Event\AlertAcknowledged;
use App\AlertDecision\Domain\Event\AlertOverridden;
use App\AlertDecision\Domain\Event\AlertRaised;
use App\AlertDecision\Domain\Event\AlertResolved;
use App\AlertDecision\Domain\Exception\AlertAlreadyResolvedException;
use App\AlertDecision\Domain\Exception\InvalidAlertTransitionException;
use App\DrugCatalog\Domain\Model\Severity;
use App\SharedKernel\Domain\PatientId;
use App\SharedKernel\Domain\UserId;
use App\SharedKernel\EventSourcing\AggregateRoot;

/**
 * Aggregate Root Event Sourced — Alerte clinique d'interaction medicamenteuse.
 *
 * Represente une alerte levee par le moteur d'analyse d'interactions
 * lorsqu'un risque d'interaction est detecte entre deux substances actives
 * dans le bilan therapeutique d'un patient.
 *
 * Machine a etats :
 *   - raise()       : creation → PENDING
 *   - acknowledge()  : PENDING → ACKNOWLEDGED
 *   - override()     : PENDING|ACKNOWLEDGED → OVERRIDDEN
 *   - resolve()      : PENDING|ACKNOWLEDGED|OVERRIDDEN → RESOLVED
 *
 * Invariants :
 *   - acknowledge() n'est permis que depuis PENDING
 *   - override() n'est permis que depuis PENDING ou ACKNOWLEDGED
 *   - resolve() est permis depuis tout statut sauf RESOLVED
 *   - une justification clinique >= 50 caracteres est requise pour un override
 */
final class ClinicalAlert extends AggregateRoot
{
    private AlertId $alertId;
    private PatientId $patientId;
    private AlertStatus $status;

    /**
     * Leve une nouvelle alerte clinique pour une interaction detectee.
     *
     * @param string $substanceA Premiere substance active impliquee
     * @param string $substanceB Deuxieme substance active impliquee
     * @param Severity $severity Niveau de severite ANSM (CI, AD, PE, APEC)
     * @param string $clinicalRisk Description du risque clinique
     */
    public static function raise(
        AlertId $alertId,
        PatientId $patientId,
        string $substanceA,
        string $substanceB,
        Severity $severity,
        string $clinicalRisk,
    ): self {
        $alert = new self();

        $alert->recordThat(new AlertRaised(
            $alertId,
            $patientId,
            $substanceA,
            $substanceB,
            $severity,
            $clinicalRisk,
        ));

        return $alert;
    }

    /**
     * Prise en compte de l'alerte par un professionnel de sante.
     *
     * @throws InvalidAlertTransitionException si le statut n'est pas PENDING
     */
    public function acknowledge(UserId $userId): void
    {
        if ($this->status !== AlertStatus::PENDING) {
            throw InvalidAlertTransitionException::fromTo($this->status, AlertStatus::ACKNOWLEDGED);
        }

        $this->recordThat(new AlertAcknowledged($this->alertId, $userId));
    }

    /**
     * Surcharge de l'alerte avec justification clinique detaillee.
     *
     * Le professionnel de sante passe outre l'alerte apres evaluation
     * du rapport benefice/risque.
     *
     * @throws InvalidAlertTransitionException si le statut est OVERRIDDEN ou RESOLVED
     */
    public function override(UserId $userId, Justification $justification): void
    {
        if ($this->status === AlertStatus::OVERRIDDEN || $this->status === AlertStatus::RESOLVED) {
            throw InvalidAlertTransitionException::fromTo($this->status, AlertStatus::OVERRIDDEN);
        }

        $this->recordThat(new AlertOverridden($this->alertId, $userId, $justification->value()));
    }

    /**
     * Resolution de l'alerte.
     *
     * @throws AlertAlreadyResolvedException si l'alerte est deja resolue
     */
    public function resolve(UserId $userId): void
    {
        if ($this->status === AlertStatus::RESOLVED) {
            throw AlertAlreadyResolvedException::forAlertId($this->alertId);
        }

        $this->recordThat(new AlertResolved($this->alertId, $userId));
    }

    public function aggregateId(): string
    {
        return $this->alertId->toString();
    }

    public function status(): AlertStatus
    {
        return $this->status;
    }

    public function patientId(): PatientId
    {
        return $this->patientId;
    }

    // -----------------------------------------------------------------------
    // Apply methods — reconstitution Event Sourcing
    // -----------------------------------------------------------------------

    protected function applyAlertRaised(AlertRaised $event): void
    {
        $this->alertId = $event->alertId();
        $this->patientId = $event->patientId();
        $this->status = AlertStatus::PENDING;
    }

    protected function applyAlertAcknowledged(AlertAcknowledged $event): void
    {
        $this->status = AlertStatus::ACKNOWLEDGED;
    }

    protected function applyAlertOverridden(AlertOverridden $event): void
    {
        $this->status = AlertStatus::OVERRIDDEN;
    }

    protected function applyAlertResolved(AlertResolved $event): void
    {
        $this->status = AlertStatus::RESOLVED;
    }
}
