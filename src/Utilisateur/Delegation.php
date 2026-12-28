<?php

declare(strict_types=1);

namespace App\Utilisateur;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Referentiel\Entity\Direction;
use App\Utilisateur\Entity\PerimetreUtilisateur;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Ce qu'un compte peut accorder, et sur quels comptes il agit (docs/03 §6). */
final readonly class Delegation
{
    /**
     * Rôles attribuables à l'écran. SUPER_ADMIN : commande console seulement (docs/03 §6).
     * ETABLISSEMENT : inscription par l'établissement lui-même (RG-120).
     */
    public const array ROLES = [Role::Directeur, Role::Responsable, Role::Agent, Role::Consultation];

    /** @param list<string> $rangEgal rôles qui peuvent accorder leur propre rang */
    public function __construct(
        private Droits $droits,
        #[Autowire(param: 'app.delegation.rang_egal')]
        private array $rangEgal,
    ) {
    }

    /** @return list<Role> */
    public function rolesAttribuables(Utilisateur $auteur): array
    {
        if (!$this->droits->possede($auteur, Permission::UtilisateurDeleguer)) {
            return [];
        }
        $role = $auteur->getRole();

        return array_values(array_filter(self::ROLES, fn (Role $r) => $r->rang() < $role->rang()
            || ($r === $role && \in_array($role->value, $this->rangEgal, true))));
    }

    /** La ligne tient-elle dans une seule ligne de l'auteur ? */
    public function couvre(Utilisateur $auteur, PerimetreUtilisateur $ligne): bool
    {
        return Role::SuperAdmin === $auteur->getRole()
            || array_any($auteur->getPerimetres(), static fn (PerimetreUtilisateur $l) => $l->contient($ligne));
    }

    /** Une unité se choisit dans les directions de l'auteur. */
    public function agitDans(Utilisateur $auteur, Direction $direction): bool
    {
        return Role::SuperAdmin === $auteur->getRole()
            || array_any($auteur->getPerimetres(), static fn (PerimetreUtilisateur $l) => $l->getDirection() === $direction);
    }

    /** Même règle que filtrer(), pour un seul compte. */
    public function voit(Utilisateur $auteur, Utilisateur $compte): bool
    {
        if (Role::SuperAdmin === $auteur->getRole()) {
            return true;
        }

        return $this->droits->possede($auteur, Permission::UtilisateurDeleguer)
            && \in_array($compte->getRole(), self::ROLES, true)
            && ($compte->getCreePar()?->getId() === $auteur->getId()
                || (Role::Directeur === $auteur->getRole() && $this->couvreTout($auteur, $compte)));
    }

    /** Limite une liste de comptes, en base, à ceux que l'auteur gère. */
    public function filtrer(QueryBuilder $requete, string $alias, Utilisateur $auteur): void
    {
        if (Role::SuperAdmin === $auteur->getRole()) {
            return;
        }
        if (!$this->droits->possede($auteur, Permission::UtilisateurDeleguer)) {
            $requete->andWhere('1 = 0');

            return;
        }
        $geres = "$alias.creePar = :delegation_auteur";
        if (Role::Directeur === $auteur->getRole()) {
            $lignes = PerimetreUtilisateur::class;
            $couverte = $this->conditionCouverte($requete, 'delegation_hors', $auteur);
            $geres .= " OR (EXISTS (SELECT delegation_une.id FROM $lignes delegation_une WHERE delegation_une.utilisateur = $alias)"
                ." AND NOT EXISTS (SELECT delegation_hors.id FROM $lignes delegation_hors WHERE delegation_hors.utilisateur = $alias AND NOT ($couverte)))";
        }
        $requete->andWhere("$alias.role IN (:delegation_roles)")->andWhere($geres)
            ->setParameter('delegation_roles', array_column(self::ROLES, 'value'))
            ->setParameter('delegation_auteur', $auteur);
    }

    /** L'auteur pourrait accorder lui-même tout ce que le compte détient déjà. */
    public function peutModifier(Utilisateur $auteur, Utilisateur $compte): bool
    {
        if (Role::SuperAdmin === $auteur->getRole()) {
            return true;
        }

        return !$this->memeCompte($auteur, $compte)
            && $this->voit($auteur, $compte)
            && \in_array($compte->getRole(), $this->rolesAttribuables($auteur), true)
            && $this->couvreTout($auteur, $compte);
    }

    /**
     * S'ajoute à peutModifier(). Dès que quelqu'un s'est connecté, changer l'adresse puis réinitialiser le mot de
     * passe livrerait le compte à l'auteur du changement.
     */
    public function peutChangerAdresse(Utilisateur $auteur, Utilisateur $compte): bool
    {
        return Role::SuperAdmin === $auteur->getRole() || null === $compte->getDerniereConnexionLe();
    }

    /**
     * Mot de passe provisoire (US-026) : celui qui le donne le connaît. Sur un compte déjà utilisé, il pourrait agir au nom
     * d'un collègue : super-administrateur seulement, comme pour l'adresse. Un super-administrateur passe par la console.
     */
    public function peutDonnerProvisoire(Utilisateur $auteur, Utilisateur $compte): bool
    {
        return !$this->memeCompte($auteur, $compte)
            && \in_array($compte->getRole(), self::ROLES, true)
            && $this->peutModifier($auteur, $compte)
            && (Role::SuperAdmin === $auteur->getRole() || null === $compte->getDerniereConnexionLe());
    }

    /** Suspendre, désactiver ou réinitialiser : n'accorde rien, donc possible même si le périmètre du compte a grandi. */
    public function peutSuspendre(Utilisateur $auteur, Utilisateur $compte): bool
    {
        return !$this->memeCompte($auteur, $compte)
            && $this->voit($auteur, $compte)
            && (Role::SuperAdmin === $auteur->getRole() || $compte->getRole()->rang() <= $auteur->getRole()->rang());
    }

    /** Rendre l'accès revient à accorder de nouveau les droits du compte. */
    public function peutRetablir(Utilisateur $auteur, Utilisateur $compte): bool
    {
        return !$this->memeCompte($auteur, $compte) && $this->peutModifier($auteur, $compte);
    }

    /** Peut-il habiliter un responsable à gérer les listes déléguées ? Seulement s'il le peut lui-même. */
    public function peutHabiliter(Utilisateur $auteur): bool
    {
        return $this->droits->possede($auteur, Permission::ReferentielGererFamille);
    }

    public function memeCompte(Utilisateur $auteur, Utilisateur $compte): bool
    {
        return $compte->getId() === $auteur->getId();
    }

    private function couvreTout(Utilisateur $auteur, Utilisateur $compte): bool
    {
        $lignes = $compte->getPerimetres();

        return [] !== $lignes && array_all($lignes, fn (PerimetreUtilisateur $ligne) => $this->couvre($auteur, $ligne));
    }

    /** Toujours vraie ou fausse, jamais NULL : NOT (NULL) laisserait passer une ligne non couverte. */
    private function conditionCouverte(QueryBuilder $requete, string $ligne, Utilisateur $auteur): string
    {
        $conditions = ['1 = 0'];
        foreach ($auteur->getPerimetres() as $rang => $sienne) {
            if ($sienne->estGlobalLecture()) {
                $conditions[] = "$ligne.globalLecture = TRUE";
                continue;
            }
            $condition = "$ligne.direction IS NOT NULL AND $ligne.direction = :delegation_direction_$rang";
            $requete->setParameter("delegation_direction_$rang", $sienne->getDirection());
            if (null !== $sienne->getSecteur()) {
                $condition .= " AND $ligne.secteur IS NOT NULL AND $ligne.secteur = :delegation_secteur_$rang";
                $requete->setParameter("delegation_secteur_$rang", $sienne->getSecteur()->value);
            }
            if (null !== $sienne->getBranche()) {
                $condition .= " AND $ligne.branche IS NOT NULL AND $ligne.branche = :delegation_branche_$rang";
                $requete->setParameter("delegation_branche_$rang", $sienne->getBranche());
            }
            $conditions[] = "($condition)";
        }

        return implode(' OR ', $conditions);
    }
}
