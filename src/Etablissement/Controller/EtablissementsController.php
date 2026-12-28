<?php

declare(strict_types=1);

namespace App\Etablissement\Controller;

use App\Acces\ChampsEtablissement;
use App\Acces\Droits;
use App\Acces\Permission;
use App\Etablissement\Actes;
use App\Etablissement\Chefs;
use App\Etablissement\ClassesOuvertes;
use App\Etablissement\Dto\SaisieActes;
use App\Etablissement\Dto\SaisieChefs;
use App\Etablissement\Dto\SaisieClasses;
use App\Etablissement\Dto\SaisieContacts;
use App\Etablissement\Dto\SaisieEquipements;
use App\Etablissement\Dto\SaisieFondateur;
use App\Etablissement\Dto\SaisieIdentite;
use App\Etablissement\Dto\SaisieLocalisation;
use App\Etablissement\Dto\SaisieProfil;
use App\Etablissement\Dto\SaisieStatut;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Equipements;
use App\Etablissement\Fondateurs;
use App\Etablissement\GestionFiche;
use App\Etablissement\GestionIdentite;
use App\Etablissement\LectureEtablissements;
use App\Etablissement\ListeEtablissements;
use App\Etablissement\OptionsSaisie;
use App\Etablissement\Rubriques;
use App\Etablissement\Statuts;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Fiche d'un établissement, une adresse par rubrique (docs/07 §3). */
#[Route('/api/etablissements', name: 'api_etablissements', requirements: ['id' => '\d+'])]
final readonly class EtablissementsController
{
    public function __construct(
        private LectureEtablissements $lecture,
        private GestionIdentite $identite,
        private GestionFiche $fiche,
        private Droits $droits,
        private ChampsEtablissement $champs,
        private Rubriques $rubriques,
    ) {
    }

    #[Route('', name: '_lister', methods: ['GET'])]
    public function lister(Request $requete, #[CurrentUser] Utilisateur $compte, ListeEtablissements $liste): JsonResponse
    {
        return new JsonResponse($liste->page($requete->query->all(), $compte));
    }

    #[Route('/filtres', name: '_filtres', methods: ['GET'])]
    public function filtres(#[CurrentUser] Utilisateur $compte, ListeEtablissements $liste): JsonResponse
    {
        return new JsonResponse($liste->filtres($compte));
    }

    #[Route('/export.{format}', name: '_exporter', requirements: ['format' => 'csv|xlsx'], methods: ['GET'])]
    public function exporter(string $format, Request $requete, #[CurrentUser] Utilisateur $compte, ListeEtablissements $liste): Response
    {
        return $liste->exporter($requete->query->all(), 'xlsx' === $format, $compte);
    }

    #[Route('/options', name: '_options', methods: ['GET'])]
    public function options(#[CurrentUser] Utilisateur $compte, OptionsSaisie $options): JsonResponse
    {
        $this->droits->exiger($compte, Permission::EtablissementCreer);

        return new JsonResponse($options->pour($compte));
    }

    #[Route('', name: '_creer', methods: ['POST'])]
    public function creer(#[MapRequestPayload] SaisieIdentite $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->lecture->presenter($this->identite->creer($saisie, $compte), $compte), 201);
    }

    #[Route('/{id}', name: '_lire', methods: ['GET'])]
    public function lire(int $id, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return $this->reponse($this->lecture->trouver($id, $compte), $compte);
    }

    #[Route('/{id}', name: '_supprimer', methods: ['DELETE'])]
    public function supprimer(int $id, #[CurrentUser] Utilisateur $compte): Response
    {
        $this->identite->supprimer($this->lecture->trouver($id, $compte, Permission::EtablissementSupprimer), $compte);

        return new Response(status: 204);
    }

    #[Route('/{id}/identite', name: '_identite', methods: ['PUT'])]
    public function identite(int $id, #[MapRequestPayload] SaisieIdentite $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->modifiable($id, $compte, 'nom', 'ordre', 'type_enseignement', 'branche', 'natures_techniques');

        return $this->enregistrer('identite', $etablissement, $compte, fn () => $this->identite->modifier($etablissement, $saisie, $compte));
    }

    #[Route('/{id}/localisation', name: '_localisation', methods: ['PUT'])]
    public function localisation(int $id, #[MapRequestPayload] SaisieLocalisation $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->modifiable($id, $compte, 'arrondissement', 'zone', 'ville', 'chefferie');

        return $this->enregistrer('localisation', $etablissement, $compte, fn () => $this->fiche->localisation($etablissement, $saisie, $compte));
    }

    #[Route('/{id}/contacts', name: '_contacts', methods: ['PUT'])]
    public function contacts(int $id, #[MapRequestPayload] SaisieContacts $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->modifiable($id, $compte, 'telephone', 'email', 'site_web', 'adresse');

        return $this->enregistrer('contacts', $etablissement, $compte, fn () => $this->fiche->contacts($etablissement, $saisie, $compte));
    }

    #[Route('/{id}/profil', name: '_profil', methods: ['PUT'])]
    public function profil(int $id, #[MapRequestPayload] SaisieProfil $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->modifiable($id, $compte, 'sous_systeme', 'cycle', 'mode_fonctionnement', 'regime', 'titre_propriete', 'superficie_m2');

        return $this->enregistrer('profil', $etablissement, $compte, fn () => $this->fiche->profil($etablissement, $saisie, $compte));
    }

    /** Droit propre aux actes, distinct de la modification de la fiche. */
    #[Route('/{id}/actes', name: '_actes', methods: ['PUT'])]
    public function actes(int $id, #[MapRequestPayload] SaisieActes $saisie, #[CurrentUser] Utilisateur $compte, Actes $actes): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, Permission::ActeSaisir);

        return $this->enregistrer('actes', $etablissement, $compte, static fn () => $actes->enregistrer($etablissement, $saisie, $compte));
    }

    #[Route('/{id}/fondateur', name: '_fondateur', methods: ['PUT'])]
    public function fondateur(int $id, #[MapRequestPayload] SaisieFondateur $saisie, #[CurrentUser] Utilisateur $compte, Fondateurs $fondateurs): JsonResponse
    {
        $etablissement = $this->modifiable($id, $compte, 'fondateur');

        return $this->enregistrer('fondateur', $etablissement, $compte, static fn () => $fondateurs->enregistrer($etablissement, $saisie, $compte));
    }

    /** Un compte établissement ajoute un chef, sans corriger les précédents (docs/03 §3 bis). */
    #[Route('/{id}/chefs', name: '_chefs', methods: ['PUT'])]
    public function chefs(int $id, #[MapRequestPayload] SaisieChefs $saisie, #[CurrentUser] Utilisateur $compte, Chefs $chefs): JsonResponse
    {
        $etablissement = $this->modifiable($id, $compte, 'chef_etablissement', ...($saisie->corrige() ? ['chefs_precedents'] : []));

        return $this->enregistrer('chefs', $etablissement, $compte, static fn () => $chefs->enregistrer($etablissement, $saisie, $compte));
    }

    /** Classes que l'établissement peut déclarer. */
    #[Route('/{id}/classes', name: '_classes_proposees', methods: ['GET'])]
    public function classesProposees(int $id, #[CurrentUser] Utilisateur $compte, ClassesOuvertes $classes): JsonResponse
    {
        return new JsonResponse($classes->proposer($this->modifiable($id, $compte, 'classes_ouvertes')));
    }

    #[Route('/{id}/classes', name: '_classes', methods: ['PUT'])]
    public function classes(int $id, #[MapRequestPayload] SaisieClasses $saisie, #[CurrentUser] Utilisateur $compte, ClassesOuvertes $classes): JsonResponse
    {
        $etablissement = $this->modifiable($id, $compte, 'classes_ouvertes');

        return $this->enregistrer('classes', $etablissement, $compte, static fn () => $classes->enregistrer($etablissement, $saisie, $compte));
    }

    /** Questions du formulaire, selon les listes et le régime. */
    #[Route('/{id}/equipements', name: '_equipements_proposes', methods: ['GET'])]
    public function equipementsProposes(int $id, #[CurrentUser] Utilisateur $compte, Equipements $equipements): JsonResponse
    {
        return new JsonResponse($equipements->proposer($this->modifiable($id, $compte, 'commodites', 'locaux')));
    }

    #[Route('/{id}/equipements', name: '_equipements', methods: ['PUT'])]
    public function equipements(int $id, #[MapRequestPayload] SaisieEquipements $saisie, #[CurrentUser] Utilisateur $compte, Equipements $equipements): JsonResponse
    {
        $etablissement = $this->modifiable($id, $compte, 'commodites', 'locaux');

        return $this->enregistrer('equipements', $etablissement, $compte, static fn () => $equipements->enregistrer($etablissement, $saisie, $compte));
    }

    #[Route('/{id}/statut', name: '_statut', methods: ['PUT'])]
    public function statut(int $id, #[MapRequestPayload] SaisieStatut $saisie, #[CurrentUser] Utilisateur $compte, Statuts $statuts): JsonResponse
    {
        $etablissement = $this->modifiable($id, $compte, 'statut');

        return $this->enregistrer('statut', $etablissement, $compte, static fn () => $statuts->changer($etablissement, $saisie, $compte));
    }

    private function modifiable(int $id, Utilisateur $compte, string ...$champs): Etablissement
    {
        $etablissement = $this->lecture->trouver($id, $compte, Permission::EtablissementModifier);
        $this->champs->exiger($compte, ...$champs);

        return $etablissement;
    }

    /** @param \Closure(): void $ecrire */
    private function enregistrer(string $rubrique, Etablissement $etablissement, Utilisateur $compte, \Closure $ecrire): JsonResponse
    {
        $this->rubriques->enregistrer($rubrique, $etablissement, $compte, $ecrire);

        return $this->reponse($etablissement, $compte);
    }

    private function reponse(Etablissement $etablissement, Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->lecture->presenter($etablissement, $compte));
    }
}
