<?php

declare(strict_types=1);

namespace App\UI\Http\Controller;

use App\DrugCatalog\Domain\Port\DrugRepositoryInterface;
use App\UI\Http\ReadModel\DrugSearchResult;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/drugs/search', name: 'api_search_drugs', methods: ['GET'])]
#[OA\Get(
    summary: 'Rechercher un medicament par denomination (autocompletion)',
    tags: ['Drug Catalog'],
)]
#[OA\Parameter(name: 'q', in: 'query', required: true, schema: new OA\Schema(type: 'string'))]
#[OA\Response(response: 200, description: 'Resultats de recherche')]
#[OA\Response(response: 400, description: 'Parametre q manquant')]
final readonly class SearchDrugsController
{
    public function __construct(
        private DrugRepositoryInterface $drugRepository,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $query = $request->query->getString('q');

        if ('' === $query) {
            return new JsonResponse(['error' => 'Missing query parameter: q'], Response::HTTP_BAD_REQUEST);
        }

        $drugs = $this->drugRepository->searchByName($query);

        $results = array_map(
            static fn ($drug) => new DrugSearchResult(
                cisCode: $drug->cisCode->toString(),
                denomination: $drug->denomination,
                activeSubstances: array_values(array_map(
                    static fn ($s) => $s->name(),
                    $drug->activeSubstances,
                )),
            ),
            $drugs,
        );

        return new JsonResponse(
            array_map(static fn (DrugSearchResult $r) => $r->toArray(), $results),
        );
    }
}
