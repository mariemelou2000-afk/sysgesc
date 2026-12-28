<?php

declare(strict_types=1);

namespace App\Geographie\Controller;

use App\Geographie\Dto\DemandeMatrice;
use App\Geographie\Dto\DemandeTrajet;
use App\Geographie\Mesures;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** En POST : des coordonnées n'ont rien à faire dans les journaux du serveur web. */
#[Route('/api/distances', name: 'api_distances', methods: ['POST'])]
final readonly class DistancesController
{
    public function __construct(private Mesures $mesures)
    {
    }

    #[Route('', name: '_trajet')]
    public function trajet(#[MapRequestPayload] DemandeTrajet $demande, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->mesures->trajet($demande, $compte));
    }

    #[Route('/matrice', name: '_matrice')]
    public function matrice(#[MapRequestPayload] DemandeMatrice $demande, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->mesures->matrice($demande, $compte));
    }

    #[Route('/matrice.{format}', name: '_exporter', requirements: ['format' => 'csv|xlsx'])]
    public function exporter(string $format, #[MapRequestPayload] DemandeMatrice $demande, #[CurrentUser] Utilisateur $compte): Response
    {
        return $this->mesures->exporter($demande, 'xlsx' === $format, $compte);
    }
}
