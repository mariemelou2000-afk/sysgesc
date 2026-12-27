<?php

declare(strict_types=1);

namespace App\Referentiel\Controller;

use App\Referentiel\Delegations;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

/** Accès : garde /api/admin, donc super-administrateur seulement (RG-111). */
#[Route('/api/admin/delegations', name: 'api_admin_delegations')]
final readonly class DelegationsController
{
    public function __construct(private Delegations $delegations)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function lister(): JsonResponse
    {
        return new JsonResponse($this->delegations->presenter());
    }

    #[Route('/{id}', name: '_activer', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function activer(int $id, Request $requete): JsonResponse
    {
        $actif = $requete->getPayload()->all()['actif'] ?? null;
        if (!\is_bool($actif)) {
            throw new BadRequestHttpException();
        }
        $this->delegations->activer($id, $actif);

        return $this->lister();
    }
}
