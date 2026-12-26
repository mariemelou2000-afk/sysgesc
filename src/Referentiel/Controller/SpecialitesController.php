<?php

declare(strict_types=1);

namespace App\Referentiel\Controller;

use App\Commun\Export\FichierCsv;
use App\Referentiel\ClassementSpecialites;
use App\Referentiel\Dto\ClassementNatures;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Accès : garde /api/admin (config/packages/security.yaml). */
#[Route('/api/admin/specialites', name: 'api_admin_specialites')]
final readonly class SpecialitesController
{
    public function __construct(private ClassementSpecialites $classement)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function lister(): JsonResponse
    {
        return new JsonResponse($this->classement->decrire());
    }

    #[Route('/natures', name: '_natures', methods: ['POST'])]
    public function classer(#[MapRequestPayload] ClassementNatures $saisie): JsonResponse
    {
        return new JsonResponse(['modifiees' => $this->classement->classer($saisie)]);
    }

    #[Route('/export', name: '_export', methods: ['GET'])]
    public function exporter(): Response
    {
        return FichierCsv::reponse('specialites.csv', ...$this->classement->exporter());
    }
}
