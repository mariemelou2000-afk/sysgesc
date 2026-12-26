<?php

declare(strict_types=1);

namespace App\Codification\Controller;

use App\Codification\Dto\ChangementCode;
use App\Codification\GestionCodes;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Accès : garde /api/admin (config/packages/security.yaml). */
#[Route('/api/admin/codes', name: 'api_admin_codes')]
final readonly class CodesController
{
    public function __construct(private GestionCodes $codes)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function apercu(): JsonResponse
    {
        return new JsonResponse($this->codes->apercu());
    }

    #[Route('/{liste}/{id<\d+>}', name: '_lire', methods: ['GET'])]
    public function lire(string $liste, int $id): JsonResponse
    {
        return new JsonResponse($this->codes->decrire($this->codes->trouver($liste, $id)));
    }

    #[Route('/{liste}/{id<\d+>}', name: '_changer', methods: ['PUT'])]
    public function changer(string $liste, int $id, #[MapRequestPayload] ChangementCode $changement): JsonResponse
    {
        $element = $this->codes->trouver($liste, $id);
        $this->codes->changer($element, $changement);

        return new JsonResponse($this->codes->decrire($element));
    }
}
