<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Controller;

use App\CompteEtablissement\Demandes;
use App\CompteEtablissement\Dto\MotifRejet;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Demandes manuelles de compte, pour les agents (US-067). Le périmètre est appliqué par Demandes. */
#[Route('/api/demandes-compte', name: 'api_demandes_compte', requirements: ['id' => '\d+'])]
final readonly class DemandesController
{
    public function __construct(private Demandes $demandes)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function lister(#[CurrentUser] Utilisateur $agent, #[MapQueryParameter] bool $traitees = false, #[MapQueryParameter] int $page = 1): JsonResponse
    {
        return new JsonResponse($this->demandes->page($agent, $traitees, $page));
    }

    #[Route('/{id}', name: '_lire', methods: ['GET'])]
    public function lire(int $id, #[CurrentUser] Utilisateur $agent): JsonResponse
    {
        return new JsonResponse($this->demandes->presenter($this->demandes->trouver($id, $agent)));
    }

    #[Route('/{id}/justificatif', name: '_justificatif', methods: ['GET'])]
    public function justificatif(int $id, #[CurrentUser] Utilisateur $agent): Response
    {
        return $this->demandes->justificatif($this->demandes->trouver($id, $agent));
    }

    #[Route('/{id}/approbation', name: '_approuver', methods: ['POST'])]
    public function approuver(int $id, #[CurrentUser] Utilisateur $agent): JsonResponse
    {
        $demande = $this->demandes->trouver($id, $agent);
        $envoye = $this->demandes->approuver($demande, $agent);

        return new JsonResponse([...$this->demandes->presenter($demande), 'courriel_envoye' => $envoye]);
    }

    #[Route('/{id}/rejet', name: '_rejeter', methods: ['POST'])]
    public function rejeter(int $id, #[MapRequestPayload] MotifRejet $saisie, #[CurrentUser] Utilisateur $agent): JsonResponse
    {
        $demande = $this->demandes->trouver($id, $agent);
        $this->demandes->rejeter($demande, $saisie->motif, $agent);

        return new JsonResponse($this->demandes->presenter($demande));
    }
}
