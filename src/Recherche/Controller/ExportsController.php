<?php

declare(strict_types=1);

namespace App\Recherche\Controller;

use App\Recherche\Dto\DemandeExport;
use App\Recherche\Export\Exports;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/exports', name: 'api_exports', requirements: ['id' => '\d+'])]
final readonly class ExportsController
{
    public function __construct(private Exports $exports)
    {
    }

    /** Le fichier est prêt dans la réponse (« PRET »), ou le sera plus tard : une notification le dit. */
    #[Route('', name: '_demander', methods: ['POST'])]
    public function demander(#[MapRequestPayload] DemandeExport $demande, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->exports->demander($demande, $compte), 201);
    }

    #[Route('', name: '_lister', methods: ['GET'])]
    public function lister(#[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->exports->lister($compte));
    }

    #[Route('/{id}/fichier', name: '_fichier', methods: ['GET'])]
    public function fichier(int $id, #[CurrentUser] Utilisateur $compte): Response
    {
        return $this->exports->servir($id, $compte);
    }
}
