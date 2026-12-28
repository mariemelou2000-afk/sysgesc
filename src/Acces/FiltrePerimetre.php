<?php

declare(strict_types=1);

namespace App\Acces;

use App\Referentiel\Entity\Ordre;
use App\Utilisateur\Entity\PerimetreUtilisateur;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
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
    public function appliquer(QueryBuilder $requete, string $alias, Utilisateur $compte, Permission $permission, string $prefixe = 'perimetre'): void
    {
        $condition = $this->condition($requete, $alias, $compte, $permission, $prefixe);
        if (null !== $condition) {
            $requete->andWhere($condition);
        }
    }

    /**
     * La condition seule, pour une sous-requête ; ses paramètres sont ajoutés à la requête.
     *
     * @param string $prefixe propre à chaque emploi dans une même requête
     *
     * @return string|null absente : tous les établissements
     */
    public function condition(QueryBuilder $requete, string $alias, Utilisateur $compte, Permission $permission, string $prefixe): ?string
    {
        $portee = $permission->portee();
        if (!\in_array($portee, [Portee::Lecture, Portee::Ecriture], true)) {
            throw new \LogicException("Permission sans périmètre : $permission->value");
        }
        if (!$this->droits->possede($compte, $permission)) {
            return '1 = 0';
        }
        if (Role::SuperAdmin === $compte->getRole()) {
            return null;
        }
        if (Role::Etablissement === $compte->getRole()) {
            $requete->setParameter("{$prefixe}_etablissement", $compte->getEtablissementId() ?? 0);

            return "$alias.id = :{$prefixe}_etablissement";
        }

        $lignes = [];
        foreach ($compte->getPerimetres() as $rang => $ligne) {
            $condition = $this->conditionLigne($requete, $alias, $ligne, Portee::Lecture === $portee, "{$prefixe}_$rang");
            if (null !== $condition) {
                $lignes[] = $condition;
            }
        }

        // Aucune ligne utilisable : aucun établissement, jamais tous.
        return [] === $lignes ? '1 = 0' : '('.implode(' OR ', $lignes).')';
    }

    private function conditionLigne(QueryBuilder $requete, string $alias, PerimetreUtilisateur $ligne, bool $lecture, string $prefixe): ?string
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
