<?php

declare(strict_types=1);

namespace App\Geographie\Proximite;

use App\Acces\FiltrePerimetre;
use App\Acces\Permission;
use App\Etablissement\Entity\Etablissement;
use App\Recherche\Champ\Valeurs;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Seule sortie des établissements trouvés par proximité. Hors du périmètre de la personne qui lit, la réponse ne porte
 * que les champs de l'exception A (docs/03 §4), sans même l'identifiant de la fiche.
 *
 * @phpstan-import-type Voisin from Voisinage
 */
final readonly class PresentationVoisins
{
    public function __construct(private EntityManagerInterface $em, private FiltrePerimetre $perimetre, private Valeurs $valeurs)
    {
    }

    /**
     * @param list<int> $concurrents à mettre en avant dans un dossier (US-099)
     *
     * @return array{rayon_m: int, total: int, resultats: list<array<string, mixed>>, sans_position: array<string, mixed>|null}
     */
    public function presenter(Voisinage $voisinage, Utilisateur $lecteur, array $concurrents = []): array
    {
        $dedans = $this->dansLePerimetre(array_column($voisinage->voisins, 'id'), $lecteur);
        $libelles = [];
        foreach (['type' => 'type_enseignement', 'ordre' => 'ordre', 'secteur' => 'secteur', 'sous_systeme' => 'sous_systeme', 'statut' => 'statut_etablissement'] as $champ => $liste) {
            $libelles[$champ] = array_column($this->valeurs->proposer($liste), 'libelle', 'code');
        }
        $resultats = [];
        foreach ($voisinage->voisins as $voisin) {
            $ici = isset($dedans[$voisin['id']]);
            // Un dossier en cours, lu plus tard par quelqu'un d'un autre périmètre.
            if (!$ici && null === $voisin['matricule']) {
                continue;
            }
            $resultat = [
                'nom' => $voisin['nom'], 'matricule' => $voisin['matricule'],
                'type' => $libelles['type'][$voisin['type']] ?? '', 'ordre' => $libelles['ordre'][$voisin['ordre']] ?? '', 'secteur' => $libelles['secteur'][$voisin['secteur']] ?? '',
                'sous_systeme' => null === $voisin['sous_systeme'] ? null : $libelles['sous_systeme'][$voisin['sous_systeme']] ?? '',
                'statut' => $libelles['statut'][$voisin['statut']] ?? '',
                'latitude' => $voisin['latitude'], 'longitude' => $voisin['longitude'], 'distance' => $voisin['distance'],
                'hors_perimetre' => !$ici,
            ];
            if (\in_array($voisin['id'], $concurrents, true)) {
                $resultat['concurrent'] = true;
            }
            $resultats[] = $ici ? ['id' => $voisin['id'], ...$resultat] : $resultat;
        }

        return [
            'rayon_m' => $voisinage->rayonM,
            'total' => $voisinage->total - \count($voisinage->voisins) + \count($resultats),
            'resultats' => $resultats,
            'sans_position' => $this->sansPosition($voisinage),
        ];
    }

    /** @return array<string, mixed>|null */
    private function sansPosition(Voisinage $voisinage): ?array
    {
        $lu = $voisinage->sansPosition;
        if (null === $lu) {
            return null;
        }

        return [
            'approximatif' => $lu['approximatif'],
            'arrondissement' => array_column($this->valeurs->proposer('arrondissement'), 'libelle', 'code')[$lu['arrondissement']] ?? '',
            'nombre_arrondissement' => $lu['nombre_arrondissement'],
            'departement' => array_column($this->valeurs->proposer('departement'), 'libelle', 'code')[$lu['departement']] ?? '',
            'nombre_departement' => $lu['nombre_departement'],
        ];
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, int>
     */
    private function dansLePerimetre(array $ids, Utilisateur $lecteur): array
    {
        if ([] === $ids) {
            return [];
        }
        $requete = $this->em->createQueryBuilder()->select('e.id')->from(Etablissement::class, 'e')->where('e.id IN (:ids)')->setParameter('ids', $ids);
        $this->perimetre->appliquer($requete, 'e', $lecteur, Permission::EtablissementVoir);
        /** @var list<int> $lus */
        $lus = $requete->getQuery()->getSingleColumnResult();

        return array_flip($lus);
    }
}
