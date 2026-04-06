<?php

declare(strict_types=1);

namespace App\UI\Http\Controller;

use App\AlertDecision\Application\Command\OverrideAlert\OverrideAlertCommand;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/alerts/{alertId}/override', name: 'api_override_alert', methods: ['POST'])]
#[OA\Post(
    summary: 'Surcharger une alerte avec justification clinique',
    tags: ['Alerts'],
)]
#[OA\RequestBody(
    required: true,
    content: new OA\JsonContent(
        required: ['userId', 'justification'],
        properties: [
            new OA\Property(property: 'userId', type: 'string'),
            new OA\Property(property: 'justification', type: 'string'),
        ],
    ),
)]
#[OA\Response(response: 200, description: 'Alerte surchargee')]
#[OA\Response(response: 400, description: 'Requete invalide')]
final readonly class OverrideAlertController
{
    public function __construct(
        private MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(string $alertId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!\is_array($data)) {
            return new JsonResponse(['error' => 'Invalid JSON'], Response::HTTP_BAD_REQUEST);
        }

        foreach (['userId', 'justification'] as $field) {
            if (!isset($data[$field]) || !\is_string($data[$field])) {
                return new JsonResponse(['error' => sprintf('Missing field: %s', $field)], Response::HTTP_BAD_REQUEST);
            }
        }

        $this->commandBus->dispatch(new OverrideAlertCommand(
            alertId: $alertId,
            userId: $data['userId'],
            justification: $data['justification'],
        ));

        return new JsonResponse(null, Response::HTTP_OK);
    }
}
