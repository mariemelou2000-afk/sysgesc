<?php

declare(strict_types=1);

namespace App\Recherche\Controller;

use App\Recherche\CarteEtablissements;
use App\Recherche\ChoixColonnes;
use App\Recherche\Dto\DemandeCarte;
use App\Recherche\Dto\DemandeRecherche;
use App\Recherche\Dto\SaisieColonnes;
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

    #[Route('/carte', name: '_carte', methods: ['POST'])]
    public function carte(#[MapRequestPayload] DemandeCarte $demande, #[CurrentUser] Utilisateur $compte, CarteEtablissements $carte): JsonResponse
    {
        return new JsonResponse($carte->lire($demande, $compte));
    }

    #[Route('/colonnes', name: '_colonnes', methods: ['GET'])]
    public function colonnes(#[CurrentUser] Utilisateur $compte, ChoixColonnes $choix): JsonResponse
    {
        return new JsonResponse($choix->decrire($compte));
    }

    #[Route('/colonnes', name: '_choisir_colonnes', methods: ['PUT'])]
    public function choisirColonnes(#[MapRequestPayload] SaisieColonnes $saisie, #[CurrentUser] Utilisateur $compte, ChoixColonnes $choix): JsonResponse
    {
        $choix->enregistrer($saisie->colonnes, $compte);

        return new JsonResponse($choix->decrire($compte));
    }
}
