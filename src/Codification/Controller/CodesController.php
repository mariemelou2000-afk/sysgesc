<?php

declare(strict_types=1);

namespace App\Codification\Controller;

use App\Codification\Dto\ChangementCode;
use App\Codification\Dto\NouvelleRegle;
use App\Codification\GestionCodes;
use App\Codification\ReglesCodeType;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Accès : garde /api/admin (config/packages/security.yaml). */
#[Route('/api/admin/codes', name: 'api_admin_codes')]
final readonly class CodesController
{
    public function __construct(private GestionCodes $codes, private ReglesCodeType $regles)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function apercu(): JsonResponse
    {
        return new JsonResponse($this->codes->apercu());
    }

    #[Route('/regles', name: '_regles', methods: ['GET'])]
    public function regles(): JsonResponse
    {
        return new JsonResponse($this->regles->decrire());
    }

    #[Route('/regles', name: '_ajouter_regle', methods: ['POST'])]
    public function ajouterRegle(#[MapRequestPayload] NouvelleRegle $saisie): JsonResponse
    {
        return new JsonResponse($this->codes->decrire($this->regles->ajouter($saisie)), 201);
    }

    #[Route('/{liste}/{id<\d{1,9}>}', name: '_lire', methods: ['GET'])]
    public function lire(string $liste, int $id): JsonResponse
    {
        return new JsonResponse($this->codes->decrire($this->codes->trouver($liste, $id)));
    }

    #[Route('/{liste}/{id<\d{1,9}>}', name: '_changer', methods: ['PUT'])]
    public function changer(string $liste, int $id, #[MapRequestPayload] ChangementCode $changement): JsonResponse
    {
        $element = $this->codes->trouver($liste, $id);
        $this->codes->changer($element, $changement);

        return new JsonResponse($this->codes->decrire($element));
    }
}
