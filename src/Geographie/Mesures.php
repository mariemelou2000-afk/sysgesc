<?php

declare(strict_types=1);

namespace App\Geographie;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Audit\ActionAudit;
use App\Audit\Journal;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Export\Feuille;
use App\Commun\Export\FichierCsv;
use App\Commun\Export\FichierExcel;
use App\Commun\Langue\Langue;
use App\Geographie\Dto\DemandeMatrice;
use App\Geographie\Dto\DemandeTrajet;
use App\Recherche\Champ\Valeurs;
use App\Recherche\Dto\DemandeRecherche;
use App\Recherche\RechercheEtablissements;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Distances à vol d'oiseau (US-095, RG-104). Un établissement se mesure à sa position validée, et seulement dans le
 * périmètre du compte : l'exception de la proximité ne s'étend pas ici.
 *
 * @phpstan-type Lieu array{id: int, nom: string, matricule: string|null, type: string|null, ordre: string|null, statut: string|null, latitude: float, longitude: float}
 */
final readonly class Mesures
{
    public function __construct(
        private Droits $droits,
        private RechercheEtablissements $recherche,
        private Valeurs $valeurs,
        private Journal $journal,
        private TranslatorInterface $traducteur,
    ) {
    }

    /** @return array{points: list<array<string, mixed>>, segments: list<int>, total: int} mètres */
    public function trajet(DemandeTrajet $demande, Utilisateur $compte): array
    {
        $this->droits->exiger($compte, Permission::EtablissementVoir);
        $ids = array_values(array_filter(array_column($demande->points, 'etablissement')));
        $lieux = [] === $ids ? [] : $this->lieux($ids, $compte, Permission::EtablissementVoir);
        $points = [];
        foreach ($demande->points as $point) {
            $points[] = null === $point->etablissement
                ? ['id' => null, 'nom' => null, 'matricule' => null, 'type' => null, 'ordre' => null, 'statut' => null, 'latitude' => (float) $point->latitude, 'longitude' => (float) $point->longitude]
                : $lieux[$point->etablissement];
        }
        $segments = [];
        for ($i = 1; $i < \count($points); ++$i) {
            $segments[] = self::entre($points[$i - 1], $points[$i]);
        }

        return ['points' => $points, 'segments' => $segments, 'total' => array_sum($segments)];
    }

    /** @return array{etablissements: list<Lieu>, distances: list<list<int>>} mètres, dans l'ordre des établissements */
    public function matrice(DemandeMatrice $demande, Utilisateur $compte, Permission $permission = Permission::EtablissementVoir): array
    {
        $this->droits->exiger($compte, $permission);
        $lieux = $this->lieux($demande->etablissements, $compte, $permission);
        $etablissements = array_map(static fn (int $id): array => $lieux[$id], $demande->etablissements);

        return [
            'etablissements' => $etablissements,
            'distances' => array_map(static fn (array $a): array => array_map(static fn (array $b): int => self::entre($a, $b), $etablissements), $etablissements),
        ];
    }

    public function exporter(DemandeMatrice $demande, bool $excel, Utilisateur $compte): Response
    {
        ['etablissements' => $etablissements, 'distances' => $distances] = $this->matrice($demande, $compte, Permission::EtablissementExporter);
        $entetes = [$this->traducteur->trans('distance.export.etablissement'), $this->traducteur->trans('distance.export.matricule'), ...array_column($etablissements, 'nom')];
        // En kilomètres, comme à l'écran.
        $lignes = array_map(static fn (array $lieu, array $ligne): array => [$lieu['nom'], $lieu['matricule'], ...array_map(static fn (int $m): float => $m / 1000, $ligne)], $etablissements, $distances);
        $nom = $this->traducteur->trans('distance.export.fichier');
        $this->journal->noter(ActionAudit::Export, 'distances', '*', ['format' => $excel ? 'xlsx' : 'csv', 'etablissements' => $demande->etablissements]);

        return $excel
            ? FichierExcel::reponse("$nom.xlsx", new Feuille($this->traducteur->trans('distance.export.feuille'), $entetes, $lignes))
            : FichierCsv::reponse("$nom.csv", $entetes, $lignes, Langue::from($this->traducteur->getLocale())->separateurCsv());
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, Lieu> par identifiant
     */
    private function lieux(array $ids, Utilisateur $compte, Permission $permission): array
    {
        /** @var list<array{id: int, nom: string, matricule: string|null, latitude: string|null, longitude: string|null, type: string, ordre: string, statut: string}> $lus */
        $lus = $this->recherche->requete(new DemandeRecherche(selection: $ids), $compte, $permission)
            ->select('e.id AS id, e.nom AS nom, e.matricule AS matricule, e.latitudeCourante AS latitude, e.longitudeCourante AS longitude')
            ->addSelect('mt.code AS type, mo.code AS ordre, ms.code AS statut')->join('e.typeEnseignement', 'mt')->join('e.ordre', 'mo')->join('e.statut', 'ms')
            ->getQuery()->getArrayResult();
        $types = array_column($this->valeurs->proposer('type_enseignement'), 'libelle', 'code');
        $ordres = array_column($this->valeurs->proposer('ordre'), 'libelle', 'code');
        $statuts = array_column($this->valeurs->proposer('statut_etablissement'), 'libelle', 'code');
        $lieux = [];
        foreach ($lus as $lu) {
            if (null === $lu['latitude'] || null === $lu['longitude']) {
                throw new ErreurMetier('distance.sans_position', ['nom' => $lu['nom']]);
            }
            $lieux[$lu['id']] = [
                'id' => $lu['id'], 'nom' => $lu['nom'], 'matricule' => $lu['matricule'], 'type' => $types[$lu['type']] ?? null, 'ordre' => $ordres[$lu['ordre']] ?? null, 'statut' => $statuts[$lu['statut']] ?? null,
                'latitude' => (float) $lu['latitude'], 'longitude' => (float) $lu['longitude'],
            ];
        }
        // Inconnu ou hors du périmètre : la même réponse.
        if ([] !== array_diff($ids, array_keys($lieux))) {
            throw new ErreurMetier('distance.etablissement_inconnu');
        }

        return $lieux;
    }

    /**
     * @param array{latitude: float, longitude: float, ...} $a
     * @param array{latitude: float, longitude: float, ...} $b
     */
    private static function entre(array $a, array $b): int
    {
        return Distance::metres($a['latitude'], $a['longitude'], $b['latitude'], $b['longitude']);
    }
}
