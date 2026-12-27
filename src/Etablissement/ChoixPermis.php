<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Secteur;
use App\Utilisateur\Entity\PerimetreUtilisateur;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Doctrine\ORM\EntityManagerInterface;

/** Directions, types, secteurs et branches où un compte peut enregistrer un établissement (docs/03 §5). */
final readonly class ChoixPermis
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** Une ligne au moins couvre tout ce qui est fourni. */
    public function couvre(Utilisateur $compte, Direction $direction, ?Secteur $secteur = null, ?Branche $branche = null): bool
    {
        return Role::SuperAdmin === $compte->getRole() || array_any(
            $compte->getPerimetres(),
            static fn (PerimetreUtilisateur $l) => $l->getDirection()?->getCode() === $direction->getCode()
                && (null === $secteur || \in_array($l->getSecteur(), [null, $secteur], true))
                && (null === $branche || \in_array($l->getBranche()?->getCode(), [null, $branche->getCode()], true)),
        );
    }

    /** @return list<TypeEnseignement> types actifs que le compte peut créer (RG-40) */
    public function types(Utilisateur $compte): array
    {
        return array_values(array_filter(
            $this->em->getRepository(TypeEnseignement::class)->findBy(['actif' => true], ['rang' => 'ASC', 'id' => 'ASC']),
            fn (TypeEnseignement $type) => $this->couvre($compte, $type->direction),
        ));
    }

    /** @return list<array{direction: int|null, secteur: string|null, branche: int|null}>|null null : aucune limite */
    public function limites(Utilisateur $compte): ?array
    {
        if (Role::SuperAdmin === $compte->getRole()) {
            return null;
        }

        return array_map(static fn (PerimetreUtilisateur $l): array => [
            'direction' => $l->getDirection()?->getId(), 'secteur' => $l->getSecteur()?->value, 'branche' => $l->getBranche()?->getId(),
        ], array_values(array_filter($compte->getPerimetres(), static fn (PerimetreUtilisateur $l) => !$l->estGlobalLecture())));
    }
}
