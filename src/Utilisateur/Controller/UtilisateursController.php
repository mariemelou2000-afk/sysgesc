<?php

declare(strict_types=1);

namespace App\Utilisateur\Controller;

use App\Utilisateur\Dto\MotifSuspension;
use App\Utilisateur\Dto\SaisieUtilisateur;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\GestionUtilisateurs;
use App\Utilisateur\LectureUtilisateurs;
use App\Utilisateur\Securite\Invitation;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Accès : AdministrationComptesVoter ; comptes visibles et actions permises : Delegation. */
#[Route('/api/admin/utilisateurs', name: 'api_admin_utilisateurs', requirements: ['id' => '\d+'])]
final readonly class UtilisateursController
{
    public function __construct(
        private LectureUtilisateurs $lecture,
        private GestionUtilisateurs $gestion,
    ) {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function lister(Request $requete, #[CurrentUser] Utilisateur $auteur): JsonResponse
    {
        return new JsonResponse($this->lecture->page($requete->query->all(), $auteur));
    }

    #[Route('/options', name: '_options', methods: ['GET'])]
    public function options(#[CurrentUser] Utilisateur $auteur): JsonResponse
    {
        return new JsonResponse($this->lecture->options($auteur));
    }

    #[Route('/{id}', name: '_lire', methods: ['GET'])]
    public function lire(int $id, #[CurrentUser] Utilisateur $auteur): JsonResponse
    {
        return new JsonResponse($this->lecture->presenter($this->lecture->trouver($id, $auteur), $auteur));
    }

    #[Route('', name: '_creer', methods: ['POST'])]
    public function creer(#[MapRequestPayload] SaisieUtilisateur $saisie, #[CurrentUser] Utilisateur $auteur, Invitation $invitation): JsonResponse
    {
        $compte = $this->gestion->creer($saisie, $auteur);

        return new JsonResponse([...$this->lecture->presenter($compte, $auteur), 'courriel_envoye' => $invitation->envoyer($compte)], 201);
    }

    #[Route('/{id}', name: '_modifier', methods: ['PUT'])]
    public function modifier(int $id, #[MapRequestPayload] SaisieUtilisateur $saisie, #[CurrentUser] Utilisateur $auteur): JsonResponse
    {
        $compte = $this->lecture->trouver($id, $auteur);
        $this->gestion->modifier($compte, $saisie, $auteur);

        return new JsonResponse($this->lecture->presenter($compte, $auteur));
    }

    /** Désactivation : un compte n'est jamais effacé. */
    #[Route('/{id}', name: '_desactiver', methods: ['DELETE'])]
    public function desactiver(int $id, #[CurrentUser] Utilisateur $auteur): JsonResponse
    {
        return $this->changer($id, $auteur, fn (Utilisateur $compte) => $this->gestion->changerActivation($compte, false, $auteur));
    }

    #[Route('/{id}/reactivation', name: '_reactiver', methods: ['POST'])]
    public function reactiver(int $id, #[CurrentUser] Utilisateur $auteur): JsonResponse
    {
        return $this->changer($id, $auteur, fn (Utilisateur $compte) => $this->gestion->changerActivation($compte, true, $auteur));
    }

    #[Route('/{id}/suspension', name: '_suspendre', methods: ['POST'])]
    public function suspendre(int $id, #[MapRequestPayload] MotifSuspension $saisie, #[CurrentUser] Utilisateur $auteur): JsonResponse
    {
        return $this->changer($id, $auteur, fn (Utilisateur $compte) => $this->gestion->suspendre($compte, $saisie->motif, $auteur));
    }

    #[Route('/{id}/suspension', name: '_lever_suspension', methods: ['DELETE'])]
    public function leverSuspension(int $id, #[CurrentUser] Utilisateur $auteur): JsonResponse
    {
        return $this->changer($id, $auteur, fn (Utilisateur $compte) => $this->gestion->leverSuspension($compte, $auteur));
    }

    #[Route('/{id}/reinitialisation', name: '_reinitialiser', methods: ['POST'])]
    public function reinitialiser(int $id, #[CurrentUser] Utilisateur $auteur): JsonResponse
    {
        $compte = $this->lecture->trouver($id, $auteur);
        $envoye = $this->gestion->reinitialiser($compte, $auteur);

        return new JsonResponse([...$this->lecture->presenter($compte, $auteur), 'courriel_envoye' => $envoye]);
    }

    /** Seule réponse qui contient le mot de passe : il n'est écrit nulle part. */
    #[Route('/{id}/mot-de-passe-provisoire', name: '_provisoire', methods: ['POST'])]
    public function provisoire(int $id, #[CurrentUser] Utilisateur $auteur): JsonResponse
    {
        $compte = $this->lecture->trouver($id, $auteur);
        $motDePasse = $this->gestion->donnerProvisoire($compte, $auteur);

        return new JsonResponse([...$this->lecture->presenter($compte, $auteur), 'mot_de_passe_provisoire' => $motDePasse], headers: ['Cache-Control' => 'no-store']);
    }

    /** @param \Closure(Utilisateur): void $action */
    private function changer(int $id, Utilisateur $auteur, \Closure $action): JsonResponse
    {
        $compte = $this->lecture->trouver($id, $auteur);
        $action($compte);

        return new JsonResponse($this->lecture->presenter($compte, $auteur));
    }
}
