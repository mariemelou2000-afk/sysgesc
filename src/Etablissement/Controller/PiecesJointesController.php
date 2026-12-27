<?php

declare(strict_types=1);

namespace App\Etablissement\Controller;

use App\Acces\Permission;
use App\Commun\Erreur\ErreurMetier;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\LectureEtablissements;
use App\Etablissement\PiecesJointes;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Ajouter ou remplacer : « acte.saisir » ; télécharger : « donnees_personnelles.voir » (docs/12, 27/12/2026). */
#[Route('/api/etablissements/{id}/pieces', name: 'api_etablissements_pieces', requirements: ['id' => '\d+', 'piece' => '\d+'])]
final readonly class PiecesJointesController
{
    public function __construct(private LectureEtablissements $lecture, private PiecesJointes $pieces)
    {
    }

    /** Formulaire « multipart/form-data » : type_piece, fichier. */
    #[Route('', name: '_ajouter', methods: ['POST'])]
    public function ajouter(int $id, Request $requete, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->modifiable($id, $compte);
        $fichier = $this->fichier($requete);
        $type = $requete->request->getString('type_piece');

        return new JsonResponse($this->pieces->presenter($this->pieces->ajouter($etablissement, ctype_digit($type) ? (int) $type : null, $fichier, $compte)), 201);
    }

    #[Route('/{piece}/remplacement', name: '_remplacer', methods: ['POST'])]
    public function remplacer(int $id, int $piece, Request $requete, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $trouvee = $this->pieces->trouver($this->modifiable($id, $compte), $piece);
        $this->pieces->remplacer($trouvee, $this->fichier($requete), $compte);

        return new JsonResponse($this->pieces->presenter($trouvee));
    }

    #[Route('/{piece}/fichier', name: '_telecharger', methods: ['GET'])]
    public function telecharger(int $id, int $piece, #[CurrentUser] Utilisateur $compte): Response
    {
        return $this->pieces->telecharger($this->pieces->trouver($this->lecture->trouver($id, $compte, Permission::DonneesPersonnellesVoir), $piece));
    }

    private function modifiable(int $id, Utilisateur $compte): Etablissement
    {
        return $this->lecture->trouver($id, $compte, Permission::ActeSaisir);
    }

    private function fichier(Request $requete): ?UploadedFile
    {
        $fichier = $requete->files->get('fichier');
        // Au-delà de post_max_size, PHP vide tout l'envoi : sans ce contrôle, le fichier paraîtrait oublié.
        if (null === $fichier && $requete->headers->get('Content-Length', '0') > ini_parse_quantity((string) \ini_get('post_max_size'))) {
            throw new ErreurMetier('erreur.trop_volumineux', statut: 413);
        }

        return $fichier instanceof UploadedFile ? $fichier : null;
    }
}
