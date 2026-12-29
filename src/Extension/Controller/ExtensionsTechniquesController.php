<?php

declare(strict_types=1);

namespace App\Extension\Controller;

use App\Extension\Dto\DemandeRecherche;
use App\Extension\Dto\SaisiePassage;
use App\Extension\PassagesPolyvalents;
use App\Extension\RechercheCiblee;
use App\Immatriculation\Dto\Motif;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Extensions techniques de la DESTP (US-071). Chaque droit est vérifié par le service, et de nouveau sous verrou. */
#[Route('/api/extensions-techniques', name: 'api_extensions_techniques', requirements: ['acte' => '\d+'])]
final readonly class ExtensionsTechniquesController
{
    public function __construct(private PassagesPolyvalents $passages)
    {
    }

    #[Route('', name: '_lister', methods: ['GET'])]
    public function lister(#[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->passages->lister($compte));
    }

    #[Route('', name: '_saisir', methods: ['POST'])]
    public function saisir(Request $requete, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->passages->presenter($this->passages->saisir(SaisiePassage::lire($requete), $compte), $compte), 201);
    }

    /** En POST : le nom cherché n'a rien à faire dans les journaux du serveur web. */
    #[Route('/recherche', name: '_chercher', methods: ['POST'])]
    public function chercher(#[MapRequestPayload] DemandeRecherche $demande, #[CurrentUser] Utilisateur $compte, RechercheCiblee $recherche): JsonResponse
    {
        return new JsonResponse($recherche->chercher($demande, $compte));
    }

    #[Route('/{acte}', name: '_voir', methods: ['GET'])]
    public function voir(int $acte, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->passages->presenter($this->passages->trouver($acte, $compte), $compte));
    }

    /** En POST : PHP ne lit un fichier que dans cette méthode. Sans fichier, la pièce est gardée. */
    #[Route('/{acte}', name: '_modifier', methods: ['POST'])]
    public function modifier(int $acte, Request $requete, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $trouve = $this->passages->trouver($acte, $compte);

        return new JsonResponse($this->passages->presenter($this->passages->modifier($trouve, SaisiePassage::lire($requete), $compte), $compte));
    }

    #[Route('/{acte}/fichier', name: '_telecharger', methods: ['GET'])]
    public function telecharger(int $acte, #[CurrentUser] Utilisateur $compte): Response
    {
        return $this->passages->telecharger($this->passages->trouver($acte, $compte));
    }

    #[Route('/{acte}/retrait', name: '_retirer', methods: ['POST'])]
    public function retirer(int $acte, #[MapRequestPayload] Motif $motif, #[CurrentUser] Utilisateur $compte): Response
    {
        $this->passages->retirer($this->passages->trouver($acte, $compte), $motif->motif, $compte);

        return new Response(status: 204);
    }

    /** L'établissement relève ensuite de la DESTP : sa fiche complète lui est ouverte. */
    #[Route('/{acte}/application', name: '_appliquer', methods: ['POST'])]
    public function appliquer(int $acte, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse(['etablissement' => $this->passages->appliquer($this->passages->trouver($acte, $compte), $compte)->getId()]);
    }
}
