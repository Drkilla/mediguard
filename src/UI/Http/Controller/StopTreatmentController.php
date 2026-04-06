<?php

declare(strict_types=1);

namespace App\UI\Http\Controller;

use App\TherapeuticRecord\Application\Command\StopTreatment\StopTreatmentCommand;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/patients/{patientId}/treatments/{treatmentId}/stop', name: 'api_stop_treatment', methods: ['POST'])]
#[OA\Post(
    summary: 'Arreter un traitement actif',
    tags: ['Treatments'],
)]
#[OA\RequestBody(
    required: true,
    content: new OA\JsonContent(
        required: ['reason', 'stoppedBy'],
        properties: [
            new OA\Property(property: 'reason', type: 'string'),
            new OA\Property(property: 'stoppedBy', type: 'string'),
        ],
    ),
)]
#[OA\Response(response: 200, description: 'Traitement arrete')]
#[OA\Response(response: 400, description: 'Requete invalide')]
final readonly class StopTreatmentController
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

        foreach (['reason', 'stoppedBy'] as $field) {
            if (!isset($data[$field]) || !\is_string($data[$field])) {
                return new JsonResponse(['error' => sprintf('Missing field: %s', $field)], Response::HTTP_BAD_REQUEST);
            }
        }

        $this->commandBus->dispatch(new StopTreatmentCommand(
            patientId: $patientId,
            treatmentId: $treatmentId,
            reason: $data['reason'],
            stoppedBy: $data['stoppedBy'],
        ));

        return new JsonResponse(null, Response::HTTP_OK);
    }
}
