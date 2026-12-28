<?php

declare(strict_types=1);

namespace App\Immatriculation\Controller;

use App\Acces\Permission;
use App\Etablissement\LectureEtablissements;
use App\Immatriculation\Dto\Commentaire;
use App\Immatriculation\Dto\DemandeVerification;
use App\Immatriculation\VerificationsProximite;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/etablissements/{id}/proximite', name: 'api_dossier_proximite', requirements: ['id' => '\d+'])]
final readonly class VerificationProximiteController
{
    public function __construct(private LectureEtablissements $lecture, private VerificationsProximite $verifications)
    {
    }

    #[Route('', name: '_voir', methods: ['GET'])]
    public function voir(int $id, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->verifications->presenter($this->lecture->trouver($id, $compte), $compte));
    }

    #[Route('', name: '_relancer', methods: ['POST'])]
    public function relancer(int $id, #[MapRequestPayload] DemandeVerification $demande, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte);
        if (!$this->verifications->peutRelancer($compte, $etablissement)) {
            throw new AccessDeniedException();
        }
        $this->verifications->relancer($etablissement, $demande->rayon_m, $compte);

        return new JsonResponse($this->verifications->presenter($etablissement, $compte));
    }

    #[Route('/commentaire', name: '_commenter', methods: ['PUT'])]
    public function commenter(int $id, #[MapRequestPayload] Commentaire $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, Permission::ImmatriculationValider);
        $this->verifications->commenter($etablissement, $saisie->commentaire);

        return new JsonResponse($this->verifications->presenter($etablissement, $compte));
    }
}
