<?php

declare(strict_types=1);

namespace App\Immatriculation\Controller;

use App\Acces\Permission;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\LectureEtablissements;
use App\Etablissement\Rubriques;
use App\Immatriculation\Dossiers;
use App\Immatriculation\Dto\Commentaire;
use App\Immatriculation\Dto\DemandeValidation;
use App\Immatriculation\Dto\Motif;
use App\Immatriculation\Validation;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Une adresse par transition du dossier (docs/07 §2). Chacune répond avec la fiche à jour. */
#[Route('/api/etablissements/{id}/dossier', name: 'api_dossier', requirements: ['id' => '\d+'], methods: ['POST'])]
final readonly class DossierController
{
    public function __construct(
        private LectureEtablissements $lecture,
        private Rubriques $rubriques,
        private Dossiers $dossiers,
        private Validation $validation,
    ) {
    }

    #[Route('/attente', name: '_attente')]
    public function mettreEnAttente(int $id, #[MapRequestPayload] Commentaire $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return $this->agir($id, $compte, Permission::ImmatriculationSoumettre, fn (Etablissement $e) => $this->dossiers->mettreEnAttente($e, $saisie->commentaire, $compte));
    }

    #[Route('/reprise', name: '_reprise')]
    public function reprendre(int $id, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return $this->agir($id, $compte, Permission::ImmatriculationSoumettre, fn (Etablissement $e) => $this->dossiers->reprendre($e, $compte));
    }

    #[Route('/soumission', name: '_soumission')]
    public function soumettre(int $id, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return $this->agir($id, $compte, Permission::ImmatriculationSoumettre, fn (Etablissement $e) => $this->dossiers->soumettre($e, $compte));
    }

    #[Route('/reouverture', name: '_reouverture')]
    public function rouvrir(int $id, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return $this->agir($id, $compte, Permission::ImmatriculationSoumettre, fn (Etablissement $e) => $this->dossiers->rouvrir($e, $compte));
    }

    /** Attribue le matricule : une transaction particulière, tenue par Validation. */
    #[Route('/validation', name: '_validation')]
    public function valider(int $id, #[MapRequestPayload] DemandeValidation $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, Permission::ImmatriculationValider);
        $this->validation->valider($etablissement, $saisie->annee, $compte);

        return new JsonResponse($this->lecture->presenter($etablissement, $compte));
    }

    #[Route('/renvoi', name: '_renvoi')]
    public function renvoyer(int $id, #[MapRequestPayload] Motif $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return $this->agir($id, $compte, Permission::ImmatriculationValider, fn (Etablissement $e) => $this->dossiers->renvoyer($e, $saisie->motif, $compte));
    }

    #[Route('/rejet', name: '_rejet')]
    public function rejeter(int $id, #[MapRequestPayload] Motif $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return $this->agir($id, $compte, Permission::ImmatriculationValider, fn (Etablissement $e) => $this->dossiers->rejeter($e, $saisie->motif, $compte));
    }

    /** @param \Closure(Etablissement): void $action */
    private function agir(int $id, Utilisateur $compte, Permission $permission, \Closure $action): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, $permission);
        $this->rubriques->enregistrer(Rubriques::DOSSIER, $etablissement, $compte, $permission, static fn () => $action($etablissement));

        return new JsonResponse($this->lecture->presenter($etablissement, $compte));
    }
}
