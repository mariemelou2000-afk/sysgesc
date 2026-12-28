<?php

declare(strict_types=1);

namespace App\Attestation\Controller;

use App\Attestation\Gabarits;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Accès : garde /api/admin (config/packages/security.yaml). */
#[Route('/api/admin/gabarits', name: 'api_admin_gabarits', requirements: ['id' => '\d+'])]
final readonly class GabaritsController
{
    public function __construct(private Gabarits $gabarits)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function lister(): JsonResponse
    {
        return new JsonResponse($this->gabarits->lister());
    }

    /** Formulaire « multipart/form-data » : direction, secteur, fichier. */
    #[Route('', name: '_deposer', methods: ['POST'])]
    public function deposer(Request $requete, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $direction = $requete->request->getString('direction');
        $fichier = $requete->files->get('fichier');
        $this->gabarits->deposer(ctype_digit($direction) ? (int) $direction : null, $requete->request->getString('secteur'), $fichier instanceof UploadedFile ? $fichier : null, $compte);

        return new JsonResponse($this->gabarits->lister(), 201);
    }

    #[Route('/{id}/fichier', name: '_telecharger', methods: ['GET'])]
    public function telecharger(int $id): Response
    {
        return $this->gabarits->telecharger($id);
    }

    /** Point de départ pour préparer un modèle : il contient toutes les balises utiles. */
    #[Route('/provisoire', name: '_provisoire', methods: ['GET'])]
    public function provisoire(): Response
    {
        return (new BinaryFileResponse($this->gabarits->chemin(null), headers: ['Content-Type' => Gabarits::MIME]))->setContentDisposition('attachment', 'gabarit-provisoire.docx');
    }
}
