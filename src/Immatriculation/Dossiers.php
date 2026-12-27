<?php

declare(strict_types=1);

namespace App\Immatriculation;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\StatutDossier;
use App\Immatriculation\Entity\DossierImmatriculation;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Vie du dossier (US-040, docs/07 §2). L'appelant vérifie le droit et tient le verrou de la fiche. */
final readonly class Dossiers
{
    /** Transitions de l'agent ; celles du validateur ont le droit « immatriculation.valider ». */
    private const array AGENT = ['mettre_en_attente', 'reprendre', 'soumettre', 'rouvrir'];

    public function __construct(
        private EntityManagerInterface $em,
        #[Target('dossier')]
        private WorkflowInterface $workflow,
        private ControlesDossier $controlesDossier,
        private GenerationMatricule $generation,
        private SeparationTaches $separation,
        private Controles $controles,
        private Droits $droits,
        private Calendrier $calendrier,
        private TranslatorInterface $traducteur,
    ) {
    }

    public function mettreEnAttente(Etablissement $e, ?string $motif, Utilisateur $auteur): void
    {
        $e->getDossier()->commentaireInterne = Controle::texte($motif);
        $this->passer($e, 'mettre_en_attente', $auteur);
    }

    public function reprendre(Etablissement $e, Utilisateur $auteur): void
    {
        $this->passer($e, 'reprendre', $auteur);
    }

    /** Un dossier rejeté redevient modifiable ; le motif du rejet reste affiché jusqu'à la nouvelle soumission. */
    public function rouvrir(Etablissement $e, Utilisateur $auteur): void
    {
        $this->passer($e, 'rouvrir', $auteur);
    }

    public function soumettre(Etablissement $e, Utilisateur $auteur): void
    {
        $dossier = $e->getDossier();
        $this->exigerPossible($dossier, 'soumettre');
        $this->exigerComplet($e);
        $dossier->noterSoumission($auteur, $this->calendrier->maintenant());
        $dossier->commentaireInterne = $dossier->motifRejet = null;
        $this->passer($e, 'soumettre', $auteur);
    }

    /** Appelé par Validation, dans sa transaction. */
    public function valider(Etablissement $e, ?int $annee, Utilisateur $auteur): void
    {
        $dossier = $e->getDossier();
        $this->generation->exigerAnnee($annee);
        $this->generation->exigerSansMatricule($e);
        $this->exigerPossible($dossier, 'valider');
        if ($this->separation->empeche($auteur, $dossier)) {
            throw new ErreurMetier('dossier.validation_par_un_autre', statut: 403);
        }
        $this->exigerComplet($e);
        $this->generation->generer($e, $annee);
        $dossier->anneeOuvertureProposee = $e->getAnneeOuvertureMatricule();
        $dossier->noterValidation($auteur, $this->calendrier->maintenant());
        $this->passer($e, 'valider', $auteur);
    }

    /** Refuse avec un message par champ (RG-01 à RG-03). */
    public function exigerComplet(Etablissement $e): void
    {
        $controle = $this->controles->ouvrir();
        foreach ($this->controlesDossier->manques($e) as $manque) {
            $controle->refuser($manque->champ, $manque->cle, $manque->parametres);
        }
        $controle->terminer($e);
    }

    /** @return array<string, mixed>|null vide : le compte ne traite pas les dossiers */
    public function presenter(Etablissement $e, Utilisateur $compte): ?array
    {
        $agent = $this->droits->permet($compte, Permission::ImmatriculationSoumettre, $e);
        if (!$agent && !$this->droits->permet($compte, Permission::ImmatriculationValider, $e)) {
            return null;
        }
        $dossier = $e->getDossier();
        $ouvert = StatutDossier::Valide !== $dossier->getStatut();

        return [
            'statut' => $dossier->getStatut()->value,
            'soumis_le' => $dossier->getSoumisLe()?->format(\DATE_ATOM),
            'soumis_par' => self::nom($dossier->getSoumisPar()),
            'valide_le' => $dossier->getValideLe()?->format(\DATE_ATOM),
            'valide_par' => self::nom($dossier->getValidePar()),
            'motif_rejet' => $dossier->motifRejet,
            'commentaire' => $dossier->commentaireInterne,
            'rubriques' => ControlesDossier::RUBRIQUES,
            'manques' => $ouvert ? array_map($this->decrire(...), $this->controlesDossier->manques($e)) : [],
            'conseils' => $ouvert ? array_map($this->decrire(...), $this->controlesDossier->conseils($e)) : [],
            // Codes à créer par le super-administrateur : la soumission est possible, pas la validation (RG-14).
            'avertissements' => $ouvert ? array_map($this->traduire(...), $this->generation->obstacles($e, $this->generation->anneeOuverture($e))) : [],
            // Pour l'affichage des boutons ; chaque adresse vérifie le droit de nouveau.
            'actions' => array_values(array_filter(self::AGENT, fn (string $t): bool => $agent && $this->workflow->can($dossier, $t))),
        ];
    }

    private function passer(Etablissement $e, string $transition, Utilisateur $auteur): void
    {
        $this->exigerPossible($e->getDossier(), $transition);
        $this->workflow->apply($e->getDossier(), $transition);
        $e->marquerModifie($auteur, $this->calendrier->maintenant());
        $this->em->flush();
    }

    private function exigerPossible(DossierImmatriculation $dossier, string $transition): void
    {
        if (!$this->workflow->can($dossier, $transition)) {
            throw new ErreurMetier('dossier.etat_incompatible', statut: 409);
        }
    }

    /** @return array{rubrique: string, champ: string, message: string} */
    private function decrire(Manque $manque): array
    {
        return ['rubrique' => $manque->rubrique, 'champ' => $manque->champ, 'message' => $this->traducteur->trans($manque->cle, $manque->parametres, 'validators')];
    }

    private function traduire(ErreurMetier $refus): string
    {
        $parametres = [];
        foreach ($refus->parametres as $nom => $valeur) {
            $parametres["%$nom%"] = (string) $valeur;
        }

        return $this->traducteur->trans($refus->cle, $parametres);
    }

    private static function nom(?Utilisateur $compte): ?string
    {
        return null === $compte ? null : trim($compte->getPrenom().' '.$compte->getNom());
    }
}
