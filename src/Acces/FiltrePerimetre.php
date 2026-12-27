<?php

declare(strict_types=1);

namespace App\Acces;

use App\Referentiel\Entity\Ordre;
use App\Utilisateur\Entity\PerimetreUtilisateur;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Doctrine\ORM\Query\Expr;
use Doctrine\ORM\QueryBuilder;

/**
 * Limite une requête aux établissements du périmètre (docs/03 §4, RG-102) : listes, recherches,
 * exports, statistiques. Mêmes règles que Droits::permet(), écrites pour la base.
 *
 * L'entité filtrée porte id, directionCourante, directionCreation, ordre et branche.
 */
final readonly class FiltrePerimetre
{
    public function __construct(private Droits $droits)
    {
    }

    /** @param string $alias établissement dans la requête */
    public function appliquer(QueryBuilder $requete, string $alias, Utilisateur $compte, Permission $permission): void
    {
        $portee = $permission->portee();
        if (!\in_array($portee, [Portee::Lecture, Portee::Ecriture], true)) {
            throw new \LogicException("Permission sans périmètre : $permission->value");
        }
        if (!$this->droits->possede($compte, $permission)) {
            $requete->andWhere('1 = 0');

            return;
        }
        if (Role::SuperAdmin === $compte->getRole()) {
            return;
        }
        if (Role::Etablissement === $compte->getRole()) {
            $requete->andWhere("$alias.id = :perimetre_etablissement")->setParameter('perimetre_etablissement', $compte->getEtablissementId() ?? 0);

            return;
        }

        $lignes = [];
        foreach ($compte->getPerimetres() as $rang => $ligne) {
            $condition = $this->condition($requete, $alias, $ligne, Portee::Lecture === $portee, "perimetre_$rang");
            if (null !== $condition) {
                $lignes[] = $condition;
            }
        }
        // Aucune ligne utilisable : aucun établissement, jamais tous.
        $requete->andWhere([] === $lignes ? '1 = 0' : new Expr\Orx($lignes));
    }

    private function condition(QueryBuilder $requete, string $alias, PerimetreUtilisateur $ligne, bool $lecture, string $prefixe): ?string
    {
        if ($ligne->estGlobalLecture()) {
            return $lecture ? '1 = 1' : null;
        }

        $requete->setParameter("{$prefixe}_direction", $ligne->getDirection());
        $conditions = [$lecture
            ? "($alias.directionCourante = :{$prefixe}_direction OR $alias.directionCreation = :{$prefixe}_direction)"
            : "$alias.directionCourante = :{$prefixe}_direction"];
        if (null !== $ligne->getSecteur()) {
            $conditions[] = "$alias.ordre IN (SELECT {$prefixe}_ordre.id FROM ".Ordre::class." {$prefixe}_ordre WHERE {$prefixe}_ordre.secteur = :{$prefixe}_secteur)";
            $requete->setParameter("{$prefixe}_secteur", $ligne->getSecteur()->value);
        }
        if (null !== $ligne->getBranche()) {
            $conditions[] = "$alias.branche = :{$prefixe}_branche";
            $requete->setParameter("{$prefixe}_branche", $ligne->getBranche());
        }

        return '('.implode(' AND ', $conditions).')';
    }
}
