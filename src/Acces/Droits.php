<?php

declare(strict_types=1);

namespace App\Acces;

use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\TypeEnseignement;
use App\Utilisateur\Entity\PerimetreUtilisateur;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Ce qu'un compte peut faire (rôle) et sur quoi (périmètre), docs/03 §3 et §4.
 * FiltrePerimetre applique les mêmes règles aux listes : toute modification se fait dans les deux.
 */
final readonly class Droits
{
    public function __construct(private Matrice $matrice, private FamillesDeleguees $delegations)
    {
    }

    /** Le compte détient-il la permission, sur au moins une partie de son périmètre ? */
    public function possede(Utilisateur $compte, Permission $permission): bool
    {
        if (!$this->matrice->accorde($compte->getRole(), $permission)) {
            return false;
        }

        return match ($permission) {
            Permission::UtilisateurDeleguer => Role::Responsable !== $compte->getRole() || $compte->peutDeleguer(),
            Permission::ReferentielGererFamille => Role::SuperAdmin === $compte->getRole()
                || ((Role::Responsable !== $compte->getRole() || $compte->peutGererReferentiels()) && [] !== $this->delegations->pour($compte)),
            Permission::ExtensionTechniqueInitier => Role::SuperAdmin === $compte->getRole()
                || array_any($compte->getPerimetres(), static fn (PerimetreUtilisateur $l) => Direction::DESTP === $l->getDirection()?->getCode()),
            default => true,
        };
    }

    /** À appeler au début d'une action qui ne porte pas sur un établissement précis, par exemple une liste. */
    public function exiger(Utilisateur $compte, Permission $permission): void
    {
        if (!$this->possede($compte, $permission)) {
            throw new AccessDeniedException();
        }
    }

    /** À appeler de nouveau une fois la fiche verrouillée et relue : un passage au polyvalent a pu changer sa direction (RG-45). */
    public function exigerSur(Utilisateur $compte, Permission $permission, CibleProtegee $cible): void
    {
        if (!$this->permet($compte, $permission, $cible)) {
            throw new AccessDeniedException();
        }
    }

    public function permet(Utilisateur $compte, Permission $permission, CibleProtegee $cible): bool
    {
        if (!$this->possede($compte, $permission)) {
            return false;
        }
        $portee = $permission->portee();
        if (Portee::SansCible === $portee) {
            return false; // La cible ne dit rien de ce droit : ne pas laisser croire qu'elle a été contrôlée.
        }
        if (Portee::ExtensionTechnique === $portee) {
            return $this->peutInitierExtension($compte, $cible);
        }

        return match ($compte->getRole()) {
            Role::SuperAdmin => true,
            Role::Etablissement => null !== $cible->getId() && $compte->getEtablissementId() === $cible->getId(),
            default => array_any($compte->getPerimetres(), fn (PerimetreUtilisateur $ligne) => $this->couvre($ligne, $cible, Portee::Lecture === $portee)),
        };
    }

    /**
     * Exception B, point 3 (docs/03 §4) : appliquer le passage au polyvalent, avant que l'établissement ne relève de la DESTP.
     * Seul cas où « acte.appliquer » sort du périmètre : permet() continue de le refuser.
     */
    public function peutAppliquerExtensionTechnique(Utilisateur $compte, CibleProtegee $cible): bool
    {
        return $this->possede($compte, Permission::ActeAppliquer) && $this->permet($compte, Permission::ExtensionTechniqueInitier, $cible);
    }

    private function couvre(PerimetreUtilisateur $ligne, CibleProtegee $cible, bool $lecture): bool
    {
        if ($ligne->estGlobalLecture()) {
            return $lecture;
        }
        $direction = $ligne->getDirection();

        return (self::memeElement($direction, $cible->getDirectionCourante()) || ($lecture && self::memeElement($direction, $cible->getDirectionCreation())))
            && $this->couvreSecteur($ligne, $cible)
            && (null === $ligne->getBranche() || self::memeElement($ligne->getBranche(), $cible->getBranche()));
    }

    private function couvreSecteur(PerimetreUtilisateur $ligne, CibleProtegee $cible): bool
    {
        return null === $ligne->getSecteur() || $ligne->getSecteur() === $cible->getSecteur();
    }

    /** Exception B (docs/03 §4, RG-45) : établissement général, encore à la DESG, du secteur de l'utilisateur DESTP. */
    private function peutInitierExtension(Utilisateur $compte, CibleProtegee $cible): bool
    {
        return TypeEnseignement::GENERAL === $cible->getTypeEnseignement()->getCode()
            && Direction::DESG === $cible->getDirectionCourante()->getCode()
            && (Role::SuperAdmin === $compte->getRole() || array_any(
                $compte->getPerimetres(),
                fn (PerimetreUtilisateur $ligne) => Direction::DESTP === $ligne->getDirection()?->getCode() && $this->couvreSecteur($ligne, $cible),
            ));
    }

    /** Par code, clé stable et unique : une cible peut venir d'une autre lecture de la base. */
    private static function memeElement(Direction|Branche|null $a, Direction|Branche|null $b): bool
    {
        return null !== $a && null !== $b && $a->getCode() === $b->getCode();
    }
}
