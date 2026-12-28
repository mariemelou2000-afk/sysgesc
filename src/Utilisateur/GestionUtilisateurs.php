<?php

declare(strict_types=1);

namespace App\Utilisateur;

use App\Commun\Erreur\ErreurMetier;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\UniteOrganisationnelle;
use App\Referentiel\Secteur;
use App\Utilisateur\Dto\SaisieUtilisateur;
use App\Utilisateur\Entity\PerimetreUtilisateur;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Repository\UtilisateurRepository;
use App\Utilisateur\Securite\AvisChangementAdresse;
use App\Utilisateur\Securite\Invitation;
use App\Utilisateur\Securite\MotDePasseProvisoire;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Création, modification et suspension des comptes (US-020), dans la limite des droits de l'auteur (US-022). */
final readonly class GestionUtilisateurs
{
    public function __construct(
        private EntityManagerInterface $em,
        private UtilisateurRepository $utilisateurs,
        private Invitation $invitation,
        private MotDePasseProvisoire $provisoire,
        private AvisChangementAdresse $avisAdresse,
        private Delegation $delegation,
        private TranslatorInterface $traducteur,
    ) {
    }

    public function creer(SaisieUtilisateur $saisie, Utilisateur $auteur): Utilisateur
    {
        $refus = new ConstraintViolationList();
        $role = Role::tryFrom($saisie->role);
        if (!\in_array($role, $this->delegation->rolesAttribuables($auteur), true)) {
            $this->refuser($refus, 'role', 'utilisateur.role_refuse');
            throw new ValidationFailedException($saisie, $refus);
        }

        $compte = new Utilisateur($saisie->email, trim($saisie->nom), $role, $saisie->langue);
        $compte->setCreePar($auteur);
        $this->invitation->bloquerMotDePasse($compte);
        $this->remplir($compte, $saisie, $role, $refus, $auteur);
        $this->enregistrer(fn () => $this->em->persist($compte));

        return $compte;
    }

    public function modifier(Utilisateur $compte, SaisieUtilisateur $saisie, Utilisateur $auteur): void
    {
        $this->exigerDroit($this->delegation->peutModifier($auteur, $compte));
        $refus = new ConstraintViolationList();
        $role = Role::tryFrom($saisie->role);
        if (!\in_array($compte->getRole(), Delegation::ROLES, true)) {
            if ($role !== $compte->getRole()) {
                $this->refuser($refus, 'role', 'utilisateur.role_fixe');
            }
            $role = $compte->getRole();
        } elseif (!\in_array($role, $this->delegation->rolesAttribuables($auteur), true)) {
            $this->refuser($refus, 'role', 'utilisateur.role_refuse');
            $role = $compte->getRole();
        }

        $ancienneAdresse = $compte->getEmail();
        $this->enregistrer(function () use ($compte, $saisie, $role, $refus, $auteur, $ancienneAdresse): void {
            $this->remplir($compte, $saisie, $role, $refus, $auteur);
            if ($ancienneAdresse !== $compte->getEmail()) {
                $this->invitation->annulerLiens($compte);
            }
        });
        if ($ancienneAdresse !== $compte->getEmail()) {
            $this->avisAdresse->envoyer($compte, $ancienneAdresse);
        }
    }

    public function suspendre(Utilisateur $compte, string $motif, Utilisateur $auteur): void
    {
        $this->exigerAutreCompte($compte, $auteur);
        $this->exigerDroit($this->delegation->peutSuspendre($auteur, $compte));
        $this->exigerEtat($compte->peutSeConnecter());
        $compte->suspendre(trim($motif));
        $this->em->flush();
    }

    public function leverSuspension(Utilisateur $compte, Utilisateur $auteur): void
    {
        $this->exigerAutreCompte($compte, $auteur);
        $this->exigerDroit($this->delegation->peutRetablir($auteur, $compte));
        $this->exigerEtat($compte->estSuspendu());
        $compte->leverSuspension();
        $this->em->flush();
    }

    /** Tient lieu de suppression : les dossiers et le journal d'audit citent les comptes. */
    public function changerActivation(Utilisateur $compte, bool $actif, Utilisateur $auteur): void
    {
        $this->exigerAutreCompte($compte, $auteur);
        $this->exigerDroit($actif ? $this->delegation->peutRetablir($auteur, $compte) : $this->delegation->peutSuspendre($auteur, $compte));
        $this->exigerEtat($compte->estActif() !== $actif);
        $compte->setActif($actif);
        $this->em->flush();
    }

    /** Coupe les sessions ouvertes, puis envoie un lien pour choisir un nouveau mot de passe. */
    public function reinitialiser(Utilisateur $compte, Utilisateur $auteur): bool
    {
        $this->exigerAutreCompte($compte, $auteur);
        $this->exigerDroit($this->delegation->peutSuspendre($auteur, $compte));
        $this->exigerEtat($compte->peutSeConnecter());
        $this->invitation->bloquerMotDePasse($compte);
        $this->em->flush();

        return $this->invitation->envoyer($compte);
    }

    /** Quand le courriel n'arrive pas (US-026) : le mot de passe rendu ne se relit nulle part. */
    public function donnerProvisoire(Utilisateur $compte, Utilisateur $auteur): string
    {
        $this->exigerAutreCompte($compte, $auteur);
        $this->exigerDroit($this->delegation->peutDonnerProvisoire($auteur, $compte));
        $this->exigerEtat($compte->peutSeConnecter());

        return $this->provisoire->donner($compte);
    }

    /** Contrôle toute la saisie avant de modifier le compte. */
    private function remplir(Utilisateur $compte, SaisieUtilisateur $saisie, Role $role, ConstraintViolationList $refus, Utilisateur $auteur): void
    {
        if (Utilisateur::normaliserEmail($saisie->email) !== $compte->getEmail() && !$this->delegation->peutChangerAdresse($auteur, $compte)) {
            $this->refuser($refus, 'email', 'utilisateur.email_fixe');
        } elseif (!\in_array($this->utilisateurs->parEmail($saisie->email), [null, $compte], true)) {
            // Ni le texte ni la clé ne disent pourquoi : le compte existant peut être hors du périmètre de l'auteur.
            $this->refuser($refus, 'email', 'utilisateur.email_refuse');
        }
        if (Role::Responsable !== $role) {
            foreach (['peut_deleguer' => $saisie->peutDeleguer, 'peut_gerer_referentiels' => $saisie->peutGererReferentiels] as $champ => $accordee) {
                if ($accordee) {
                    $this->refuser($refus, $champ, 'utilisateur.autorisation_responsable');
                }
            }
        }
        // Déjà accordée, elle peut rester : sans effet tant que la direction n'a pas de délégation active.
        if ($saisie->peutGererReferentiels && !$compte->peutGererReferentiels() && !$this->delegation->peutHabiliter($auteur)) {
            $this->refuser($refus, 'peut_gerer_referentiels', 'utilisateur.autorisation_non_detenue');
        }
        $unite = null;
        if (null !== $saisie->unite) {
            $unite = $this->choisi(UniteOrganisationnelle::class, $saisie->unite, $compte->getUnite());
            if (null === $unite) {
                $this->refuser($refus, 'unite', 'referentiel.valeur_inconnue');
            } elseif ($unite !== $compte->getUnite() && !$this->delegation->agitDans($auteur, $unite->direction)) {
                $this->refuser($refus, 'unite', 'utilisateur.unite_hors');
            }
        }
        $lignes = $this->lirePerimetres($compte, $saisie, $role, $refus, $auteur);
        if ($refus->count() > 0) {
            throw new ValidationFailedException($saisie, $refus);
        }

        $compte->setEmail($saisie->email);
        $compte->definirIdentite(trim($saisie->nom), $this->vide($saisie->prenom), $this->vide($saisie->telephone));
        $compte->setLangue($saisie->langue);
        $compte->definirRole($role, $saisie->peutDeleguer, $saisie->peutGererReferentiels);
        $compte->setUnite($unite);
        $compte->definirPerimetres(...$lignes);
    }

    /** @return list<PerimetreUtilisateur> */
    private function lirePerimetres(Utilisateur $compte, SaisieUtilisateur $saisie, Role $role, ConstraintViolationList $refus, Utilisateur $auteur): array
    {
        $attendus = \in_array($role, Delegation::ROLES, true);
        if ($attendus !== ([] !== $saisie->perimetres)) {
            $this->refuser($refus, 'perimetres', $attendus ? 'utilisateur.perimetre_requis' : 'utilisateur.perimetre_inutile');

            return [];
        }

        $lignes = [];
        foreach (array_values($saisie->perimetres) as $rang => $recue) {
            [$ligne, $champ, $cle] = $this->lireLigne($compte, \is_array($recue) ? $recue : []);
            if (null !== $ligne && array_any($lignes, static fn (PerimetreUtilisateur $l) => $l->memeEtendue($ligne))) {
                [$ligne, $champ, $cle] = [null, 'direction', 'utilisateur.perimetre_double'];
            }
            if (null !== $ligne && !$this->delegation->couvre($auteur, $ligne)) {
                [$ligne, $champ, $cle] = [null, 'direction', 'utilisateur.perimetre_hors'];
            }
            if (null === $ligne) {
                $this->refuser($refus, "perimetres.$rang.$champ", $cle);
                continue;
            }
            $lignes[] = $ligne;
        }

        return $lignes;
    }

    /**
     * @param array<mixed> $recue
     *
     * @return array{PerimetreUtilisateur|null, string, string} ligne, ou champ fautif et clé du refus
     */
    private function lireLigne(Utilisateur $compte, array $recue): array
    {
        [$idDirection, $codeSecteur, $idBranche] = [$recue['direction'] ?? null, $recue['secteur'] ?? null, $recue['branche'] ?? null];
        if (true === ($recue['global_lecture'] ?? false)) {
            return null === $idDirection && null === $codeSecteur && null === $idBranche
                ? [PerimetreUtilisateur::globalLecture($compte), '', '']
                : [null, 'global_lecture', 'utilisateur.global_seul'];
        }

        $actuelles = $compte->getPerimetres();
        $direction = $this->choisi(Direction::class, $idDirection, ...array_map(static fn (PerimetreUtilisateur $l) => $l->getDirection(), $actuelles));
        if (null === $direction) {
            return [null, 'direction', 'utilisateur.perimetre_direction'];
        }
        $secteur = \is_string($codeSecteur) ? Secteur::tryFrom($codeSecteur) : null;
        if (null === $secteur && null !== $codeSecteur) {
            return [null, 'secteur', 'referentiel.valeur_inconnue'];
        }
        $branche = null;
        if (null !== $idBranche) {
            $branche = $this->choisi(Branche::class, $idBranche, ...array_map(static fn (PerimetreUtilisateur $l) => $l->getBranche(), $actuelles));
            if ($branche?->typeEnseignement->direction !== $direction) {
                return [null, 'branche', 'utilisateur.branche_autre_direction'];
            }
        }

        return [PerimetreUtilisateur::direction($compte, $direction, $secteur, $branche), '', ''];
    }

    /**
     * Élément actif, ou désactivé mais déjà choisi sur ce compte.
     *
     * @template T of Referentiel
     *
     * @param class-string<T> $classe
     *
     * @return T|null
     */
    private function choisi(string $classe, mixed $id, ?Referentiel ...$actuels): ?Referentiel
    {
        $element = \is_int($id) ? $this->em->find($classe, $id) : null;

        return null !== $element && ($element->estActif() || \in_array($element, $actuels, true)) ? $element : null;
    }

    private function exigerAutreCompte(Utilisateur $compte, Utilisateur $auteur): void
    {
        if ($compte->getId() === $auteur->getId()) {
            throw new ErreurMetier('utilisateur.soi_meme', statut: 409);
        }
    }

    private function exigerDroit(bool $accorde): void
    {
        if (!$accorde) {
            throw new AccessDeniedException();
        }
    }

    private function exigerEtat(bool $compatible): void
    {
        if (!$compatible) {
            throw new ErreurMetier('utilisateur.etat_incompatible', statut: 409);
        }
    }

    /** @param \Closure(): mixed $ecriture */
    private function enregistrer(\Closure $ecriture): void
    {
        try {
            $this->em->wrapInTransaction($ecriture);
        } catch (UniqueConstraintViolationException) {
            // Contrôlé avant l'écriture : un autre administrateur vient de prendre cette adresse.
            throw new ErreurMetier('erreur.conflit', statut: 409);
        }
    }

    private function refuser(ConstraintViolationList $refus, string $champ, string $cle): void
    {
        $refus->add(new ConstraintViolation($this->traducteur->trans($cle, [], 'validators'), $cle, [], null, $champ, null));
    }

    private function vide(?string $texte): ?string
    {
        $texte = trim((string) $texte);

        return '' === $texte ? null : $texte;
    }
}
