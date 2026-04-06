<?php

declare(strict_types=1);

namespace App\UI\Http\Controller;

use App\InteractionAnalysis\Application\Query\GetPatientInteractions\GetPatientInteractionsQuery;
use App\UI\Http\ReadModel\InteractionReadModel;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/patients/{patientId}/interactions', name: 'api_get_patient_interactions', methods: ['GET'])]
#[OA\Get(
    summary: 'Consulter les interactions medicamenteuses du patient',
    tags: ['Interactions'],
)]
#[OA\Response(response: 200, description: 'Liste des interactions detectees')]
final class GetPatientInteractionsController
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
        /** @var list<InteractionReadModel> $interactions */
        $interactions = $this->handle(new GetPatientInteractionsQuery($patientId));

        return new JsonResponse(
            array_map(static fn (InteractionReadModel $i) => $i->toArray(), $interactions),
        );
    }
}
