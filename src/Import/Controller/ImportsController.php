<?php

declare(strict_types=1);

namespace App\Import\Controller;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Commun\Export\FichierExcel;
use App\Commun\Langue\Langue;
use App\Fichier\Reception;
use App\Import\Depot;
use App\Import\LectureImports;
use App\Import\Modele\GenerateurModele;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Import des établissements existants (docs/08) : permission import.lancer, et ses propres imports seulement. */
#[Route('/api/imports', name: 'api_imports', requirements: ['id' => '\d{1,9}'])]
final readonly class ImportsController
{
    public function __construct(private LectureImports $lecture, private Depot $depot, private Droits $droits)
    {
    }

    #[Route('/modele', name: '_modele', methods: ['GET'])]
    public function modele(Request $requete, #[CurrentUser] Utilisateur $compte, GenerateurModele $generateur): Response
    {
        $this->droits->exiger($compte, Permission::ImportLancer);
        $langue = Langue::tryFrom($requete->getLocale()) ?? Langue::PAR_DEFAUT;

        return FichierExcel::envoyer($generateur->generer($compte, $langue), Langue::Anglais === $langue ? 'import-template.xlsx' : 'modele-import.xlsx');
    }

    #[Route('', name: '_lister', methods: ['GET'])]
    public function lister(#[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->lecture->lister($compte));
    }

    /** Formulaire « multipart/form-data » : fichier. */
    #[Route('', name: '_deposer', methods: ['POST'])]
    public function deposer(Request $requete, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $this->droits->exiger($compte, Permission::ImportLancer);

        return new JsonResponse($this->lecture->presenter($this->depot->deposer(Reception::fichier($requete), $compte)), 201);
    }

    #[Route('/{id}', name: '_lire', methods: ['GET'])]
    public function lire(int $id, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->lecture->presenter($this->lecture->trouver($id, $compte)));
    }

    /** Corps : {"colonnes": {"0": "matricule", "3": null}}, par position ; une colonne absente est ignorée. */
    #[Route('/{id}/correspondance', name: '_correspondance', methods: ['PUT'])]
    public function correspondance(int $id, Request $requete, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $lot = $this->lecture->trouver($id, $compte);
        $colonnes = $requete->getPayload()->all()['colonnes'] ?? null;
        if (!\is_array($colonnes)) {
            throw new BadRequestHttpException();
        }
        $this->depot->correspondre($lot, $colonnes);

        return new JsonResponse($this->lecture->presenter($lot));
    }
}
