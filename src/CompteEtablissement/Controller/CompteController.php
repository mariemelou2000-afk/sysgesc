<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Controller;

use App\Acces\Permission;
use App\CompteEtablissement\GestionCompte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\LectureEtablissements;
use App\Utilisateur\Dto\MotifSuspension;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Compte d'un établissement, vu par les agents de son périmètre (US-069). */
#[Route('/api/etablissements/{id}/compte', name: 'api_etablissements_compte', requirements: ['id' => '\d+'])]
final readonly class CompteController
{
    public function __construct(private GestionCompte $gestion, private LectureEtablissements $lecture)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function lire(int $id, #[CurrentUser] Utilisateur $auteur): JsonResponse
    {
        return $this->reponse($this->etablissement($id, $auteur));
    }

    #[Route('/suspension', name: '_suspendre', methods: ['POST'])]
    public function suspendre(int $id, #[MapRequestPayload] MotifSuspension $saisie, #[CurrentUser] Utilisateur $auteur): JsonResponse
    {
        $etablissement = $this->etablissement($id, $auteur);
        $this->gestion->suspendre($etablissement, $saisie->motif);

        return $this->reponse($etablissement);
    }

    #[Route('/suspension', name: '_lever', methods: ['DELETE'])]
    public function lever(int $id, #[CurrentUser] Utilisateur $auteur): JsonResponse
    {
        $etablissement = $this->etablissement($id, $auteur);
        $this->gestion->leverSuspension($etablissement);

        return $this->reponse($etablissement);
    }

    #[Route('', name: '_reinitialiser', methods: ['DELETE'])]
    public function reinitialiser(int $id, #[CurrentUser] Utilisateur $auteur): JsonResponse
    {
        $etablissement = $this->etablissement($id, $auteur);
        $this->gestion->reinitialiser($etablissement);

        return $this->reponse($etablissement);
    }

    /** Seule réponse qui contient le mot de passe : il n'est écrit nulle part (US-026). */
    #[Route('/mot-de-passe-provisoire', name: '_provisoire', methods: ['POST'])]
    public function provisoire(int $id, #[CurrentUser] Utilisateur $auteur): JsonResponse
    {
        $etablissement = $this->etablissement($id, $auteur);

        return $this->reponse($etablissement, ['mot_de_passe_provisoire' => $this->gestion->donnerProvisoire($etablissement)]);
    }

    private function etablissement(int $id, Utilisateur $auteur): Etablissement
    {
        return $this->lecture->trouver($id, $auteur, Permission::CompteEtablissementGerer);
    }

    /** @param array<string, string> $autres */
    private function reponse(Etablissement $etablissement, array $autres = []): JsonResponse
    {
        return new JsonResponse([...$this->gestion->presenter($etablissement), ...$autres], headers: ['Cache-Control' => 'no-store']);
    }
}
