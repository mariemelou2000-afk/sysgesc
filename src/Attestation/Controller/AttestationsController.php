<?php

declare(strict_types=1);

namespace App\Attestation\Controller;

use App\Acces\Permission;
use App\Attestation\Attestations;
use App\Attestation\Dto\DemandeAttestation;
use App\Attestation\Dto\Remise;
use App\Attestation\Entity\Attestation;
use App\Attestation\Suivi;
use App\Etablissement\LectureEtablissements;
use App\Etablissement\PiecesJointes;
use App\Fichier\Reception;
use App\Immatriculation\Dto\Motif;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Le document contient le nom du fondateur : le télécharger demande le même droit que le générer. */
#[Route('/api/etablissements/{id}/attestations', name: 'api_attestations', requirements: ['id' => '\d+', 'attestation' => '\d+', 'version' => '\d+'])]
final readonly class AttestationsController
{
    public function __construct(private LectureEtablissements $lecture, private Attestations $attestations, private Suivi $suivi, private PiecesJointes $pieces)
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

    /** Formulaire « multipart/form-data » : fichier. */
    #[Route('/{attestation}/scan', name: '_scan', methods: ['POST'])]
    public function deposerScan(int $id, int $attestation, Request $requete, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $fichier = Reception::fichier($requete);

        return $this->suivre($id, $attestation, $compte, Permission::AttestationSuivre, fn (Attestation $a) => $this->suivi->deposerScan($a, $fichier, $compte));
    }

    #[Route('/{attestation}/scan', name: '_scan_telecharger', methods: ['GET'])]
    public function telechargerScan(int $id, int $attestation, #[CurrentUser] Utilisateur $compte): Response
    {
        $trouvee = $this->attestations->trouver($this->lecture->trouver($id, $compte, Permission::AttestationSuivre), $attestation);

        return $this->pieces->telecharger($trouvee->getPieceSignee() ?? throw new NotFoundHttpException());
    }

    #[Route('/{attestation}/remise', name: '_remise', methods: ['POST'])]
    public function remettre(int $id, int $attestation, #[MapRequestPayload] Remise $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return $this->suivre($id, $attestation, $compte, Permission::AttestationSuivre, fn (Attestation $a) => $this->suivi->remettre($a, $saisie, $compte));
    }

    #[Route('/{attestation}/annulation', name: '_annulation', methods: ['POST'])]
    public function annuler(int $id, int $attestation, #[MapRequestPayload] Motif $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return $this->suivre($id, $attestation, $compte, Permission::AttestationAnnuler, fn (Attestation $a) => $this->suivi->annuler($a, $saisie->motif, $compte));
    }

    /** @param \Closure(Attestation): void $action */
    private function suivre(int $id, int $attestation, Utilisateur $compte, Permission $permission, \Closure $action): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, $permission);
        $action($this->attestations->trouver($etablissement, $attestation));

        return new JsonResponse($this->attestations->presenter($etablissement, $compte));
    }
}
