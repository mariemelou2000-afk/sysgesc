<?php

declare(strict_types=1);

namespace App\Immatriculation\Controller;

use App\Acces\Permission;
use App\Attestation\MatriculeSigne;
use App\Codification\BlocMatricule;
use App\Etablissement\LectureEtablissements;
use App\Immatriculation\Corrections;
use App\Immatriculation\CorrectionsImport;
use App\Immatriculation\Dto\CorrectionMatricule;
use App\Immatriculation\Dto\SaisieMatricule;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Correction exceptionnelle du matricule (US-042). */
#[Route('/api/etablissements/{id}/matricule', name: 'api_matricule', requirements: ['id' => '\d+'])]
final readonly class CorrectionMatriculeController
{
    public function __construct(
        private LectureEtablissements $lecture,
        private Corrections $corrections,
        private CorrectionsImport $import,
        private MatriculeSigne $signe,
    ) {
    }

    /**
     * Matricule généré : « blocs » et « annee » à recalculer. Matricule importé : « saisie », celui du document.
     *
     * @param array<mixed> $blocs parties fausses (BlocMatricule)
     */
    #[Route('', name: '_apercu', methods: ['GET'])]
    public function apercu(int $id, #[CurrentUser] Utilisateur $compte, #[MapQueryParameter] ?int $annee = null, #[MapQueryParameter] array $blocs = [], #[MapQueryParameter] ?string $saisie = null): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, Permission::MatriculeCorrectionExceptionnelle);
        $faux = array_map(static fn (mixed $bloc): BlocMatricule => (\is_string($bloc) ? BlocMatricule::tryFrom($bloc) : null) ?? throw new NotFoundHttpException(), array_values($blocs));

        $apercu = match (true) {
            // Plus rien à corriger : reste l'historique.
            $this->signe->est($etablissement) => ['mode' => 'signe', 'matricule' => $etablissement->getMatricule()],
            $etablissement->estMatriculeImporte() => $this->import->apercu($etablissement, $saisie),
            default => $this->corrections->apercu($etablissement, $annee, $faux),
        };

        return new JsonResponse([...$apercu, 'historique' => $this->corrections->historique($etablissement)]);
    }

    #[Route('', name: '_correction', methods: ['POST'])]
    public function corriger(int $id, #[MapRequestPayload] CorrectionMatricule $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, Permission::MatriculeCorrectionExceptionnelle);
        $this->corrections->corriger($etablissement, $saisie, $compte);

        return new JsonResponse($this->lecture->presenter($etablissement, $compte));
    }

    #[Route('/saisie', name: '_saisie', methods: ['POST'])]
    public function ressaisir(int $id, #[MapRequestPayload] SaisieMatricule $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, Permission::MatriculeCorrectionExceptionnelle);
        $this->import->corriger($etablissement, $saisie, $compte);

        return new JsonResponse($this->lecture->presenter($etablissement, $compte));
    }
}
