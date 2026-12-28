<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Etablissement\Entity\Etablissement;
use App\Recherche\Champ\Valeurs;
use App\Recherche\Dto\DemandeCarte;
use App\Referentiel\Secteur;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Carte du répertoire (US-094) : positions validées de la vue affichée, limitées au périmètre du compte (RG-107).
 * Les points trop proches à ce zoom sont réunis en base : le nombre de repères ne dépend pas de celui des établissements.
 */
final readonly class CarteEtablissements
{
    /** Côté d'une case de regroupement, en pixels, sur des tuiles de 256. */
    private const int CASE = 64;
    /** Couleur au choix => liste de ses valeurs. */
    private const array LISTES = ['SECTEUR' => 'secteur', 'TYPE_ENSEIGNEMENT' => 'type_enseignement', 'STATUT' => 'statut_etablissement'];

    public function __construct(
        private EntityManagerInterface $em,
        private Droits $droits,
        private RechercheEtablissements $recherche,
        private Valeurs $valeurs,
    ) {
    }

    /** @return array<string, mixed> */
    public function lire(DemandeCarte $demande, Utilisateur $compte): array
    {
        $this->droits->exiger($compte, Permission::EtablissementVoir);
        $requete = $this->recherche->requete($demande->recherche, $compte, Permission::EtablissementVoir);
        /** @var array{total: int|string, localises: int|string, sud: string|null, nord: string|null, ouest: string|null, est: string|null} $bilan */
        $bilan = (clone $requete)->select('COUNT(e.id) AS total, COUNT(e.latitudeCourante) AS localises')
            ->addSelect('MIN(e.latitudeCourante) AS sud, MAX(e.latitudeCourante) AS nord, MIN(e.longitudeCourante) AS ouest, MAX(e.longitudeCourante) AS est')
            ->getQuery()->getSingleResult();
        [$ids, $groupes] = (int) $bilan['localises'] > 0 ? $this->regrouper($requete, $demande) : [[], []];

        return [
            'points' => $this->points($ids, $demande->couleur),
            'groupes' => $groupes,
            'legende' => array_map(static fn (array $v): array => ['code' => $v['code'], 'libelle' => $v['libelle']], $this->valeurs->proposer(self::LISTES[$demande->couleur])),
            'localises' => (int) $bilan['localises'],
            'sans_position' => (int) $bilan['total'] - (int) $bilan['localises'],
            // De tout le résultat, pour le cadrer.
            'emprise' => null === $bilan['sud'] ? null : self::emprise($bilan),
        ];
    }

    /** @return array{list<int>, list<array<string, mixed>>} établissements seuls dans leur case, puis groupes */
    private function regrouper(QueryBuilder $requete, DemandeCarte $demande): array
    {
        $taille = 360 * self::CASE / (256 * 2 ** $demande->zoom);
        // Des cases entières : un groupe au bord ne change pas quand la carte glisse.
        $bord = static fn (float $degres, int $plus): string => (string) ((floor($degres / $taille) + $plus) * $taille);
        /** @var list<array{nombre: int|string, id: int|string, latitude: string, longitude: string, sud: string, nord: string, ouest: string, est: string}> $cases */
        $cases = (clone $requete)->select('COUNT(e.id) AS nombre, MIN(e.id) AS id, AVG(e.latitudeCourante) AS latitude, AVG(e.longitudeCourante) AS longitude')
            ->addSelect('MIN(e.latitudeCourante) AS sud, MAX(e.latitudeCourante) AS nord, MIN(e.longitudeCourante) AS ouest, MAX(e.longitudeCourante) AS est')
            ->addSelect('ENTIER(e.latitudeCourante / :taille) AS HIDDEN ligne, ENTIER(e.longitudeCourante / :taille) AS HIDDEN colonne')
            ->andWhere('e.latitudeCourante >= :sud AND e.latitudeCourante < :nord AND e.longitudeCourante >= :ouest AND e.longitudeCourante < :est')
            ->setParameter('taille', $taille)->setParameter('sud', $bord($demande->sud, 0))->setParameter('nord', $bord($demande->nord, 1))
            ->setParameter('ouest', $bord($demande->ouest, 0))->setParameter('est', $bord($demande->est, 1))
            ->groupBy('ligne, colonne')->getQuery()->getArrayResult();
        $ids = $groupes = [];
        foreach ($cases as $case) {
            if (1 === (int) $case['nombre']) {
                $ids[] = (int) $case['id'];
            } else {
                $groupes[] = ['nombre' => (int) $case['nombre'], 'latitude' => round((float) $case['latitude'], 6), 'longitude' => round((float) $case['longitude'], 6), 'emprise' => self::emprise($case)];
            }
        }

        return [$ids, $groupes];
    }

    /**
     * @param list<int> $ids déjà limités au périmètre
     *
     * @return list<array<string, mixed>>
     */
    private function points(array $ids, string $couleur): array
    {
        if ([] === $ids) {
            return [];
        }
        /** @var list<array{id: int, nom: string, matricule: string|null, latitude: string, longitude: string, type: string, ordre: string, secteur: Secteur, statut: string}> $lus */
        $lus = $this->em->createQueryBuilder()->from(Etablissement::class, 'e')
            ->select('e.id AS id, e.nom AS nom, e.matricule AS matricule, e.latitudeCourante AS latitude, e.longitudeCourante AS longitude')
            ->addSelect('t.code AS type, o.code AS ordre, o.secteur AS secteur, s.code AS statut')
            ->join('e.typeEnseignement', 't')->join('e.ordre', 'o')->join('e.statut', 's')
            ->where('e.id IN (:ids)')->setParameter('ids', $ids)->orderBy('e.nom')->addOrderBy('e.id')->getQuery()->getArrayResult();
        $types = array_column($this->valeurs->proposer('type_enseignement'), 'libelle', 'code');
        $ordres = array_column($this->valeurs->proposer('ordre'), 'libelle', 'code');
        $statuts = array_column($this->valeurs->proposer('statut_etablissement'), 'libelle', 'code');

        return array_map(static fn (array $l): array => [
            'id' => $l['id'], 'nom' => $l['nom'], 'matricule' => $l['matricule'], 'latitude' => (float) $l['latitude'], 'longitude' => (float) $l['longitude'],
            'type' => $types[$l['type']] ?? '', 'ordre' => $ordres[$l['ordre']] ?? '', 'statut' => $statuts[$l['statut']] ?? '',
            'categorie' => match ($couleur) {
                'SECTEUR' => $l['secteur']->value,
                'STATUT' => $l['statut'],
                default => $l['type'],
            },
        ], $lus);
    }

    /**
     * @param array<string, int|string|null> $bornes
     *
     * @return array{sud: float, nord: float, ouest: float, est: float}
     */
    private static function emprise(array $bornes): array
    {
        return ['sud' => (float) $bornes['sud'], 'nord' => (float) $bornes['nord'], 'ouest' => (float) $bornes['ouest'], 'est' => (float) $bornes['est']];
    }
}
