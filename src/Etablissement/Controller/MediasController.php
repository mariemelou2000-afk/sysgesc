<?php

declare(strict_types=1);

namespace App\Etablissement\Controller;

use App\Acces\Permission;
use App\Etablissement\Dto\MotifRejet;
use App\Etablissement\Dto\SaisieLegende;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\LectureEtablissements;
use App\Etablissement\Medias;
use App\Fichier\Reception;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Photos d'un établissement (US-063) : « media.televerser » et « media.valider ». */
#[Route('/api/etablissements/{id}/medias', name: 'api_etablissements_medias', requirements: ['id' => '\d+', 'media' => '\d+'])]
final readonly class MediasController
{
    public function __construct(private LectureEtablissements $lecture, private Medias $medias)
    {
    }

    /** Catégories proposées et taille de la galerie. */
    #[Route('', name: '_proposes', methods: ['GET'])]
    public function proposer(int $id, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $this->lecture->trouver($id, $compte, Permission::MediaTeleverser);

        return new JsonResponse($this->medias->proposer());
    }

    /** Formulaire « multipart/form-data » : categorie_media, legende, fichier. */
    #[Route('', name: '_ajouter', methods: ['POST'])]
    public function ajouter(int $id, Request $requete, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, Permission::MediaTeleverser);
        $categorie = $requete->request->getString('categorie_media');
        $this->medias->ajouter($etablissement, ctype_digit($categorie) ? (int) $categorie : null, $requete->request->getString('legende'), Reception::fichier($requete), $compte);

        return $this->reponse($etablissement, $compte, 201);
    }

    #[Route('/{media}', name: '_legender', methods: ['PUT'])]
    public function legender(int $id, int $media, #[MapRequestPayload] SaisieLegende $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, Permission::MediaTeleverser);
        $this->medias->legender($etablissement, $media, $saisie->legende, $compte);

        return $this->reponse($etablissement, $compte);
    }

    #[Route('/{media}', name: '_supprimer', methods: ['DELETE'])]
    public function supprimer(int $id, int $media, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, Permission::MediaTeleverser);
        $this->medias->supprimer($etablissement, $media, $compte);

        return $this->reponse($etablissement, $compte);
    }

    #[Route('/{media}/validation', name: '_valider', methods: ['POST'])]
    public function valider(int $id, int $media, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return $this->traiter($id, $media, null, $compte);
    }

    #[Route('/{media}/rejet', name: '_rejeter', methods: ['POST'])]
    public function rejeter(int $id, int $media, #[MapRequestPayload] MotifRejet $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return $this->traiter($id, $media, $saisie->motif, $compte);
    }

    #[Route('/{media}/fichier', name: '_fichier', methods: ['GET'])]
    public function fichier(int $id, int $media, #[CurrentUser] Utilisateur $compte): Response
    {
        return $this->medias->servir($this->lecture->trouver($id, $compte), $media, false, $compte);
    }

    #[Route('/{media}/miniature', name: '_miniature', methods: ['GET'])]
    public function miniature(int $id, int $media, #[CurrentUser] Utilisateur $compte): Response
    {
        return $this->medias->servir($this->lecture->trouver($id, $compte), $media, true, $compte);
    }

    private function traiter(int $id, int $media, ?string $motif, Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, Permission::MediaValider);
        $this->medias->traiter($etablissement, $media, $motif, $compte);

        return $this->reponse($etablissement, $compte);
    }

    private function reponse(Etablissement $etablissement, Utilisateur $compte, int $statut = 200): JsonResponse
    {
        return new JsonResponse($this->lecture->presenter($etablissement, $compte), $statut);
    }
}
