<?php

declare(strict_types=1);

namespace App\UI\Http\Controller;

use App\TherapeuticRecord\Application\Command\AddTreatment\AddTreatmentCommand;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/patients/{patientId}/treatments', name: 'api_add_treatment', methods: ['POST'])]
#[OA\Post(
    summary: 'Ajouter un traitement au bilan therapeutique',
    tags: ['Treatments'],
)]
#[OA\RequestBody(
    required: true,
    content: new OA\JsonContent(
        required: ['treatmentId', 'drugCisCode', 'drugDenomination', 'activeSubstances', 'dose', 'frequency', 'route'],
        properties: [
            new OA\Property(property: 'treatmentId', type: 'string'),
            new OA\Property(property: 'drugCisCode', type: 'string'),
            new OA\Property(property: 'drugDenomination', type: 'string'),
            new OA\Property(property: 'activeSubstances', type: 'array', items: new OA\Items(type: 'string')),
            new OA\Property(property: 'dose', type: 'string'),
            new OA\Property(property: 'frequency', type: 'string'),
            new OA\Property(property: 'route', type: 'string'),
        ],
    ),
)]
#[OA\Response(response: 201, description: 'Traitement ajoute')]
#[OA\Response(response: 400, description: 'Requete invalide')]
final readonly class AddTreatmentController
{
    public function __construct(
        private MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(string $patientId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!\is_array($data)) {
            return new JsonResponse(['error' => 'Invalid JSON'], Response::HTTP_BAD_REQUEST);
        }

        foreach (['treatmentId', 'drugCisCode', 'drugDenomination', 'activeSubstances', 'dose', 'frequency', 'route'] as $field) {
            if (!isset($data[$field])) {
                return new JsonResponse(['error' => sprintf('Missing field: %s', $field)], Response::HTTP_BAD_REQUEST);
            }
        }

        if (!\is_array($data['activeSubstances']) || [] === $data['activeSubstances']) {
            return new JsonResponse(['error' => 'activeSubstances must be a non-empty array'], Response::HTTP_BAD_REQUEST);
        }

        /** @var list<string> $substances */
        $substances = array_values($data['activeSubstances']);

        $this->commandBus->dispatch(new AddTreatmentCommand(
            patientId: $patientId,
            treatmentId: $data['treatmentId'],
            drugCisCode: $data['drugCisCode'],
            drugDenomination: $data['drugDenomination'],
            activeSubstances: $substances,
            posologyDose: $data['dose'],
            posologyFrequency: $data['frequency'],
            posologyRoute: $data['route'],
        ));

        return new JsonResponse(null, Response::HTTP_CREATED);
    }
}
