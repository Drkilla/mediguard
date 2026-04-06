<?php

declare(strict_types=1);

namespace App\UI\Http\Controller;

use App\AlertDecision\Application\Query\GetPatientAlerts\GetPatientAlertsQuery;
use App\UI\Http\ReadModel\AlertReadModel;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/patients/{patientId}/alerts', name: 'api_get_patient_alerts', methods: ['GET'])]
#[OA\Get(
    summary: 'Consulter les alertes PENDING/ACKNOWLEDGED du patient',
    tags: ['Alerts'],
)]
#[OA\Response(response: 200, description: 'Liste des alertes actives')]
final class GetPatientAlertsController
{
    use HandleTrait;

    public function __construct(
        #[Target('queryBus')]
        MessageBusInterface $queryBus,
    ) {
        $this->messageBus = $queryBus;
    }

    public function __invoke(string $patientId): JsonResponse
    {
        /** @var list<AlertReadModel> $alerts */
        $alerts = $this->handle(new GetPatientAlertsQuery($patientId));

        return new JsonResponse(
            array_map(static fn (AlertReadModel $a) => $a->toArray(), $alerts),
        );
    }
}
