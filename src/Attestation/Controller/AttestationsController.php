<?php

declare(strict_types=1);

namespace App\Attestation\Controller;

use App\Acces\Permission;
use App\Attestation\Attestations;
use App\Attestation\Dto\DemandeAttestation;
use App\Etablissement\LectureEtablissements;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Le document contient le nom du fondateur : le télécharger demande le même droit que le générer. */
#[Route('/api/etablissements/{id}/attestations', name: 'api_attestations', requirements: ['id' => '\d+', 'attestation' => '\d+', 'version' => '\d+'])]
final readonly class AttestationsController
{
    public function __construct(private LectureEtablissements $lecture, private Attestations $attestations)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function lire(int $id, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->attestations->presenter($this->lecture->trouver($id, $compte, Permission::AttestationSuivre), $compte));
    }

    #[Route('', name: '_generer', methods: ['POST'])]
    public function generer(int $id, #[MapRequestPayload] DemandeAttestation $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, Permission::AttestationGenerer);
        $this->attestations->generer($etablissement, $saisie, $compte);

        return new JsonResponse($this->attestations->presenter($etablissement, $compte), 201);
    }

    #[Route('/{attestation}/versions/{version}/fichier', name: '_telecharger', methods: ['GET'])]
    public function telecharger(int $id, int $attestation, int $version, #[CurrentUser] Utilisateur $compte): Response
    {
        return $this->attestations->telecharger($this->lecture->trouver($id, $compte, Permission::AttestationGenerer), $attestation, $version);
    }
}
