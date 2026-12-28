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
use App\Import\Rapport;
use App\Import\Traitement\Traitement;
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
    public function __construct(private LectureImports $lecture, private Depot $depot, private Traitement $traitement, private Droits $droits)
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

    /** N'écrit rien dans le répertoire ; traitée en arrière-plan. */
    #[Route('/{id}/simulation', name: '_simuler', methods: ['POST'])]
    public function simuler(int $id, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return $this->lancer($id, true, $compte);
    }

    #[Route('/{id}/execution', name: '_executer', methods: ['POST'])]
    public function executer(int $id, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return $this->lancer($id, false, $compte);
    }

    /** Filtres : resultat (CREEE, MISE_A_JOUR, IGNOREE, ERREUR, AVERTISSEMENT) et page. */
    #[Route('/{id}/lignes', name: '_lignes', methods: ['GET'])]
    public function lignes(int $id, Request $requete, #[CurrentUser] Utilisateur $compte, Rapport $rapport): JsonResponse
    {
        $lot = $this->lecture->trouver($id, $compte);

        return new JsonResponse($rapport->page($lot, $requete->query->getString('resultat'), $requete->query->getInt('page', 1)));
    }

    /** Décision devant un homonyme. Corps : {"creer": true}. */
    #[Route('/{id}/lignes/{rang}', name: '_decider', requirements: ['rang' => '\d{1,9}'], methods: ['PUT'])]
    public function decider(int $id, int $rang, Request $requete, #[CurrentUser] Utilisateur $compte, Rapport $rapport): Response
    {
        $lot = $this->lecture->trouver($id, $compte);
        $creer = $requete->getPayload()->all()['creer'] ?? null;
        if (!\is_bool($creer)) {
            throw new BadRequestHttpException();
        }
        $rapport->decider($lot, $rang, $creer);

        return new Response(status: 204);
    }

    #[Route('/{id}/rapport.xlsx', name: '_rapport', methods: ['GET'])]
    public function rapport(int $id, #[CurrentUser] Utilisateur $compte, Rapport $rapport): Response
    {
        return $rapport->exporter($this->lecture->trouver($id, $compte));
    }

    private function lancer(int $id, bool $simulation, Utilisateur $compte): JsonResponse
    {
        $lot = $this->lecture->trouver($id, $compte);
        $this->traitement->lancer($lot, $simulation);

        return new JsonResponse($this->lecture->presenter($lot), 202);
    }
}
