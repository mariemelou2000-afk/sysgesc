<?php

declare(strict_types=1);

namespace App\Recherche\Controller;

use App\Recherche\Dto\DemandeRecherche;
use App\Recherche\RechercheEtablissements;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/etablissements', name: 'api_recherche')]
final readonly class RechercheController
{
    /** En POST : les critères peuvent porter un nom de personne, qui n'a rien à faire dans une adresse. */
    #[Route('/recherche', name: '_etablissements', methods: ['POST'])]
    public function rechercher(#[MapRequestPayload] DemandeRecherche $demande, #[CurrentUser] Utilisateur $compte, RechercheEtablissements $recherche): JsonResponse
    {
        return new JsonResponse($recherche->page($demande, $compte));
    }
}
