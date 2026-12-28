<?php

declare(strict_types=1);

namespace App\Geographie\Controller;

use App\Geographie\Dto\DemandeProximite;
use App\Geographie\Proximite\Proximite;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** En POST : la position d'une personne n'a rien à faire dans les journaux du serveur web. */
#[Route('/api/proximite', name: 'api_proximite')]
final readonly class ProximiteController
{
    public function __construct(private Proximite $proximite)
    {
    }

    #[Route('', name: '_options', methods: ['GET'])]
    public function options(#[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->proximite->options($compte));
    }

    #[Route('', name: '_chercher', methods: ['POST'])]
    public function chercher(#[MapRequestPayload] DemandeProximite $demande, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->proximite->chercher($demande, $compte));
    }

    #[Route('/export.{format}', name: '_exporter', requirements: ['format' => 'csv|xlsx'], methods: ['POST'])]
    public function exporter(string $format, #[MapRequestPayload] DemandeProximite $demande, #[CurrentUser] Utilisateur $compte): Response
    {
        return $this->proximite->exporter($demande, 'xlsx' === $format, $compte);
    }
}
