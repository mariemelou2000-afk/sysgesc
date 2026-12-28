<?php

declare(strict_types=1);

namespace App\Import\Controller;

use App\Import\Dto\SaisieAlias;
use App\Import\GestionAlias;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Accès : garde /api/admin, donc super-administrateur seulement. */
#[Route('/api/admin/alias-import', name: 'api_admin_alias_import')]
final readonly class AliasController
{
    public function __construct(private GestionAlias $alias)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function lister(): JsonResponse
    {
        return new JsonResponse($this->alias->lister());
    }

    #[Route('', name: '_ajouter', methods: ['POST'])]
    public function ajouter(#[MapRequestPayload] SaisieAlias $saisie): JsonResponse
    {
        $this->alias->ajouter($saisie);

        return new JsonResponse($this->alias->lister(), 201);
    }

    #[Route('/{id}', name: '_supprimer', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function supprimer(int $id): JsonResponse
    {
        $this->alias->supprimer($id);

        return new JsonResponse($this->alias->lister());
    }
}
