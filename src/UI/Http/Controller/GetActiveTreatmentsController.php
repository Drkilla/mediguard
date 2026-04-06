<?php

declare(strict_types=1);

namespace App\UI\Http\Controller;

use App\TherapeuticRecord\Application\Query\GetActiveTreatments\GetActiveTreatmentsQuery;
use App\UI\Http\ReadModel\TreatmentReadModel;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/patients/{patientId}/treatments', name: 'api_get_active_treatments', methods: ['GET'])]
#[OA\Get(
    summary: 'Lister les traitements actifs du patient',
    tags: ['Treatments'],
)]
#[OA\Response(response: 200, description: 'Liste des traitements actifs')]
final class GetActiveTreatmentsController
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
        /** @var list<TreatmentReadModel> $treatments */
        $treatments = $this->handle(new GetActiveTreatmentsQuery($patientId));

        return new JsonResponse(
            array_map(static fn (TreatmentReadModel $t) => $t->toArray(), $treatments),
        );
    }
}
