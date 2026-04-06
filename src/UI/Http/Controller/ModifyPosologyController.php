<?php

declare(strict_types=1);

namespace App\UI\Http\Controller;

use App\TherapeuticRecord\Application\Command\ModifyPosology\ModifyPosologyCommand;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/patients/{patientId}/treatments/{treatmentId}/modify-posology', name: 'api_modify_posology', methods: ['POST'])]
#[OA\Post(
    summary: 'Modifier la posologie d\'un traitement actif',
    tags: ['Treatments'],
)]
#[OA\RequestBody(
    required: true,
    content: new OA\JsonContent(
        required: ['dose', 'frequency', 'route', 'reason', 'modifiedBy'],
        properties: [
            new OA\Property(property: 'dose', type: 'string'),
            new OA\Property(property: 'frequency', type: 'string'),
            new OA\Property(property: 'route', type: 'string'),
            new OA\Property(property: 'reason', type: 'string'),
            new OA\Property(property: 'modifiedBy', type: 'string'),
        ],
    ),
)]
#[OA\Response(response: 200, description: 'Posologie modifiee')]
#[OA\Response(response: 400, description: 'Requete invalide')]
final readonly class ModifyPosologyController
{
    public function __construct(
        private MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(string $patientId, string $treatmentId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!\is_array($data)) {
            return new JsonResponse(['error' => 'Invalid JSON'], Response::HTTP_BAD_REQUEST);
        }

        foreach (['dose', 'frequency', 'route', 'reason', 'modifiedBy'] as $field) {
            if (!isset($data[$field]) || !\is_string($data[$field])) {
                return new JsonResponse(['error' => sprintf('Missing field: %s', $field)], Response::HTTP_BAD_REQUEST);
            }
        }

        $this->commandBus->dispatch(new ModifyPosologyCommand(
            patientId: $patientId,
            treatmentId: $treatmentId,
            dose: $data['dose'],
            frequency: $data['frequency'],
            route: $data['route'],
            reason: $data['reason'],
            modifiedBy: $data['modifiedBy'],
        ));

        return new JsonResponse(null, Response::HTTP_OK);
    }
}
