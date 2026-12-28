<?php

declare(strict_types=1);

namespace App\Geographie\Proximite;

use App\Acces\FiltrePerimetre;
use App\Acces\Permission;
use App\Commun\Erreur\ErreurMetier;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\StatutDossier;
use App\Geographie\Distance;
use App\Geographie\Dto\DemandeProximite;
use App\Recherche\Champ\Valeurs;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Secteur;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Exception A au cloisonnement (docs/03 §4, RG-106) : seule requête qui lit des établissements hors du périmètre.
 * Ne sert qu'à la vérification de proximité. Le résultat passe toujours par PresentationVoisins avant de sortir.
 *
 * @phpstan-import-type SansPosition from Voisinage
 */
final readonly class RechercheVoisins
{
    /** @param list<string> $inactifs statuts écartés par défaut (RG-109) */
    public function __construct(
        private EntityManagerInterface $em,
        private FiltrePerimetre $perimetre,
        private Valeurs $valeurs,
        #[Autowire(param: 'app.proximite.resultats_maximum')]
        private int $maximum,
        #[Autowire(param: 'app.proximite.statuts_inactifs')]
        private array $inactifs,
    ) {
    }

    /** Autour d'un point ; $demande apporte les filtres. */
    public function chercher(Centre $centre, int $rayonM, DemandeProximite $demande, Utilisateur $compte): Voisinage
    {
        $requete = $this->requete($centre, $demande, $compte);
        $rectangle = Distance::rectangle($centre->latitude, $centre->longitude, $rayonM);
        $distance = $this->distance($requete, $centre);
        $requete->andWhere('e.latitudeCourante BETWEEN :sud AND :nord AND e.longitudeCourante BETWEEN :ouest AND :est')->andWhere("$distance <= :rayon")
            ->setParameter('sud', (string) $rectangle['sud'])->setParameter('nord', (string) $rectangle['nord'])
            ->setParameter('ouest', (string) $rectangle['ouest'])->setParameter('est', (string) $rectangle['est'])->setParameter('rayon', $rayonM);
        /** @var list<array{id: int, nom: string, matricule: string|null, type: string, ordre: string, secteur: Secteur, sous_systeme: string|null, statut: string, latitude: string, longitude: string, distance: int|string|float}> $lus */
        $lus = (clone $requete)->select('e.id AS id, e.nom AS nom, e.matricule AS matricule, t.code AS type, o.code AS ordre, o.secteur AS secteur')
            ->addSelect('ss.code AS sous_systeme, s.code AS statut, e.latitudeCourante AS latitude, e.longitudeCourante AS longitude')->addSelect("$distance AS distance")
            ->orderBy('distance')->addOrderBy('e.id')->setMaxResults($this->maximum)->getQuery()->getArrayResult();
        $voisins = array_map(static fn (array $l): array => [
            'id' => $l['id'], 'nom' => $l['nom'], 'matricule' => $l['matricule'], 'type' => $l['type'], 'ordre' => $l['ordre'], 'secteur' => $l['secteur']->value,
            'sous_systeme' => $l['sous_systeme'], 'statut' => $l['statut'], 'latitude' => (float) $l['latitude'], 'longitude' => (float) $l['longitude'], 'distance' => (int) $l['distance'],
        ], $lus);
        $total = \count($voisins) < $this->maximum ? \count($voisins) : (int) (clone $requete)->select('COUNT(e.id)')->getQuery()->getSingleScalarResult();

        return new Voisinage($rayonM, $voisins, $total, $this->sansPosition($centre, $demande, $compte));
    }

    /**
     * Ceux que la recherche ne peut pas voir (RG-107), avec les mêmes filtres.
     *
     * @return SansPosition|null
     */
    private function sansPosition(Centre $centre, DemandeProximite $demande, Utilisateur $compte): ?array
    {
        $connu = $centre->etablissement?->arrondissement;
        $lieu = $connu ?? $this->arrondissementProche($centre, $compte);
        if (null === $lieu) {
            return null;
        }
        /** @var array{arrondissement: int|string|null, departement: int|string} $nombres */
        $nombres = $this->requete($centre, $demande, $compte)
            ->select('SUM(CASE WHEN e.arrondissement = :arrondissement THEN 1 ELSE 0 END) AS arrondissement, COUNT(e.id) AS departement')
            ->join('e.arrondissement', 'a')->andWhere('a.departement = :departement AND e.latitudeCourante IS NULL')
            ->setParameter('arrondissement', $lieu)->setParameter('departement', $lieu->departement)->getQuery()->getSingleResult();

        return [
            'approximatif' => null === $connu,
            'arrondissement' => $lieu->getCode(), 'nombre_arrondissement' => (int) $nombres['arrondissement'],
            'departement' => $lieu->departement->getCode(), 'nombre_departement' => (int) $nombres['departement'],
        ];
    }

    /** Sans limites géographiques, le plus proche établissement localisé dit où l'on est (RG-107). */
    private function arrondissementProche(Centre $centre, Utilisateur $compte): ?Arrondissement
    {
        $requete = $this->base($compte)->andWhere('e.latitudeCourante IS NOT NULL AND e.arrondissement IS NOT NULL');
        /** @var array{id: int|string}|null $proche */
        $proche = $requete->select('IDENTITY(e.arrondissement) AS id')->addSelect($this->distance($requete, $centre).' AS HIDDEN distance')
            ->orderBy('distance')->addOrderBy('e.id')->setMaxResults(1)->getQuery()->getOneOrNullResult();

        return null === $proche ? null : $this->em->find(Arrondissement::class, (int) $proche['id']);
    }

    private function requete(Centre $centre, DemandeProximite $demande, Utilisateur $compte): QueryBuilder
    {
        $requete = $this->base($compte)->join('e.typeEnseignement', 't')->join('e.ordre', 'o')->join('e.statut', 's')->leftJoin('e.sousSysteme', 'ss');
        if (null !== $centre->etablissement) {
            $requete->andWhere('e.id <> :centre')->setParameter('centre', $centre->etablissement->getId());
        }
        if ([] !== $demande->secteurs) {
            $requete->andWhere('o.secteur IN (:secteurs)')->setParameter('secteurs', array_column($demande->secteurs, 'value'));
        }
        foreach (['ordre' => ['e.ordre', $demande->ordres], 'type_enseignement' => ['e.typeEnseignement', $demande->types], 'sous_systeme' => ['e.sousSysteme', $demande->sous_systemes], 'statut_etablissement' => ['e.statut', $demande->statuts]] as $liste => [$champ, $codes]) {
            if ([] === $codes) {
                continue;
            }
            $ids = $this->valeurs->identifier($liste, $codes);
            if ([] !== array_diff($codes, array_keys($ids))) {
                throw new ErreurMetier('recherche.valeur_inconnue');
            }
            $requete->andWhere("$champ IN (:$liste)")->setParameter($liste, array_values($ids));
        }
        // Un statut demandé est une réponse à cette question : l'écarter en silence laisserait croire à l'absence de voisins.
        if (!$demande->inactifs && [] === $demande->statuts && [] !== $this->inactifs) {
            $requete->andWhere('s.code NOT IN (:inactifs)')->setParameter('inactifs', $this->inactifs);
        }

        return $requete;
    }

    /** Dans le périmètre : tous les dossiers sauf les rejetés ; ailleurs : les établissements immatriculés seulement. */
    private function base(Utilisateur $compte): QueryBuilder
    {
        $requete = $this->em->createQueryBuilder()->from(Etablissement::class, 'e')
            ->where('e.statutDossier <> :rejete')->setParameter('rejete', StatutDossier::Rejete->value);
        $ici = $this->perimetre->condition($requete, 'e', $compte, Permission::EtablissementVoir, 'perimetre');
        if (null !== $ici) {
            $requete->andWhere("$ici OR e.matricule IS NOT NULL");
        }

        return $requete;
    }

    private function distance(QueryBuilder $requete, Centre $centre): string
    {
        $requete->setParameter('latitude', (string) $centre->latitude)->setParameter('longitude', (string) $centre->longitude);

        return 'DISTANCE_M(:latitude, :longitude, e.latitudeCourante, e.longitudeCourante)';
    }
}
