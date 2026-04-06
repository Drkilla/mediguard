<?php

declare(strict_types=1);

namespace App\UI\Http\Controller;

use App\AlertDecision\Application\Command\ResolveAlert\ResolveAlertCommand;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/alerts/{alertId}/resolve', name: 'api_resolve_alert', methods: ['POST'])]
#[OA\Post(
    summary: 'Resoudre une alerte',
    tags: ['Alerts'],
)]
#[OA\RequestBody(
    required: true,
    content: new OA\JsonContent(
        required: ['userId'],
        properties: [
            new OA\Property(property: 'userId', type: 'string'),
        ],
    ),
)]
#[OA\Response(response: 200, description: 'Alerte resolue')]
#[OA\Response(response: 400, description: 'Requete invalide')]
final readonly class ResolveAlertController
{
    public function __construct(
        private MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(string $alertId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!\is_array($data) || !isset($data['userId']) || !\is_string($data['userId'])) {
            return new JsonResponse(['error' => 'Missing field: userId'], Response::HTTP_BAD_REQUEST);
        }

        $this->commandBus->dispatch(new ResolveAlertCommand(
            alertId: $alertId,
            userId: $data['userId'],
        ));

        return new JsonResponse(null, Response::HTTP_OK);
    }
}
