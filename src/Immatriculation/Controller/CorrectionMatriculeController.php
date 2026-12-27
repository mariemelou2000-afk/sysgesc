<?php

declare(strict_types=1);

namespace App\Immatriculation\Controller;

use App\Acces\Permission;
use App\Etablissement\LectureEtablissements;
use App\Immatriculation\Corrections;
use App\Immatriculation\Dto\CorrectionMatricule;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Correction exceptionnelle du matricule (US-042). */
#[Route('/api/etablissements/{id}/matricule', name: 'api_matricule', requirements: ['id' => '\d+'])]
final readonly class CorrectionMatriculeController
{
    public function __construct(
        private LectureEtablissements $lecture,
        private Corrections $corrections,
    ) {
    }

    #[Route('', name: '_apercu', methods: ['GET'])]
    public function apercu(int $id, #[CurrentUser] Utilisateur $compte, #[MapQueryParameter] ?int $annee = null): JsonResponse
    {
        return new JsonResponse($this->corrections->apercu($this->lecture->trouver($id, $compte, Permission::MatriculeCorrectionExceptionnelle), $annee));
    }

    #[Route('', name: '_correction', methods: ['POST'])]
    public function corriger(int $id, #[MapRequestPayload] CorrectionMatricule $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, Permission::MatriculeCorrectionExceptionnelle);
        $this->corrections->corriger($etablissement, $saisie, $compte);

        return new JsonResponse($this->lecture->presenter($etablissement, $compte));
    }
}
