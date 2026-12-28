<?php

declare(strict_types=1);

namespace App\Recherche\Controller;

use App\Recherche\Dto\SaisieFiltre;
use App\Recherche\FiltresEnregistres;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Chaque réponse donne la liste à jour. */
#[Route('/api/filtres', name: 'api_filtres_enregistres', requirements: ['id' => '\d+'])]
final readonly class FiltresEnregistresController
{
    public function __construct(private FiltresEnregistres $filtres)
    {
    }

    #[Route('', name: '_lister', methods: ['GET'])]
    public function lister(#[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->filtres->pour($compte));
    }

    #[Route('', name: '_creer', methods: ['POST'])]
    public function creer(#[MapRequestPayload] SaisieFiltre $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $this->filtres->creer($saisie, $compte);

        return new JsonResponse($this->filtres->pour($compte), 201);
    }

    #[Route('/{id}', name: '_modifier', methods: ['PUT'])]
    public function modifier(int $id, #[MapRequestPayload] SaisieFiltre $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $this->filtres->modifier($id, $saisie, $compte);

        return new JsonResponse($this->filtres->pour($compte));
    }

    #[Route('/{id}', name: '_supprimer', methods: ['DELETE'])]
    public function supprimer(int $id, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $this->filtres->supprimer($id, $compte);

        return new JsonResponse($this->filtres->pour($compte));
    }
}
