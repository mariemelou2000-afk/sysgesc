<?php

declare(strict_types=1);

namespace App\Geographie\Proximite;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Audit\ActionAudit;
use App\Audit\Journal;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Export\Feuille;
use App\Commun\Export\FichierCsv;
use App\Commun\Export\FichierExcel;
use App\Commun\Http\Debit;
use App\Commun\Langue\Langue;
use App\Etablissement\Entity\Etablissement;
use App\Geographie\Dto\DemandeProximite;
use App\Recherche\Champ\Valeurs;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Recherche de proximité (US-096, US-097) : chaque appel est compté, limité et journalisé. */
final readonly class Proximite
{
    private const int RAYON_MINIMUM_M = 100;

    public function __construct(
        private EntityManagerInterface $em,
        private Droits $droits,
        private RechercheVoisins $recherche,
        private PresentationVoisins $presentation,
        private Valeurs $valeurs,
        private Journal $journal,
        private Calendrier $calendrier,
        private TranslatorInterface $traducteur,
        #[Target('proximite_compte.limiter')]
        private RateLimiterFactoryInterface $limiteur,
        #[Autowire(param: 'app.proximite.rayon_defaut_km')]
        private int|float $rayonDefautKm,
        #[Autowire(param: 'app.proximite.rayon_max_km')]
        private int|float $rayonMaximumKm,
    ) {
    }

    /** @return array<string, mixed> bornes du rayon et valeurs des filtres */
    public function options(Utilisateur $compte): array
    {
        $this->droits->exiger($compte, Permission::ProximiteVerifier);

        return [
            'rayon_minimum_m' => self::RAYON_MINIMUM_M, 'rayon_defaut_m' => $this->rayonDefaut(), 'rayon_maximum_m' => (int) round($this->rayonMaximumKm * 1000),
            'filtres' => array_map($this->valeurs->proposer(...), [
                'secteurs' => 'secteur', 'ordres' => 'ordre', 'types' => 'type_enseignement', 'sous_systemes' => 'sous_systeme', 'statuts' => 'statut_etablissement',
            ]),
        ];
    }

    /** @return array<string, mixed> */
    public function chercher(DemandeProximite $demande, Utilisateur $compte): array
    {
        $this->droits->exiger($compte, Permission::ProximiteVerifier);
        [$centre, $voisinage] = $this->executer($demande, $compte);
        $this->noter(ActionAudit::Proximite, $centre, $voisinage);

        return ['centre' => null === $centre->etablissement ? null : ['id' => $centre->etablissement->getId(), 'nom' => $centre->etablissement->getNom(), 'latitude' => $centre->latitude, 'longitude' => $centre->longitude]]
            + $this->presentation->presenter($voisinage, $compte);
    }

    public function exporter(DemandeProximite $demande, bool $excel, Utilisateur $compte): Response
    {
        $this->droits->exiger($compte, Permission::ProximiteVerifier);
        $this->droits->exiger($compte, Permission::EtablissementExporter);
        [$centre, $voisinage] = $this->executer($demande, $compte);
        $presente = $this->presentation->presenter($voisinage, $compte);
        $this->noter(ActionAudit::Export, $centre, $voisinage, ['format' => $excel ? 'xlsx' : 'csv']);

        // Les colonnes de l'exception A, pour toutes les lignes : aucune n'en dit plus qu'une autre.
        $champs = ['nom', 'matricule', 'type', 'ordre', 'secteur', 'sous_systeme', 'statut', 'latitude', 'longitude', 'distance'];
        $entetes = array_map(fn (string $champ): string => $this->traducteur->trans("proximite.export.$champ"), [...$champs, 'perimetre']);
        $lignes = [];
        foreach ($presente['resultats'] as $resultat) {
            $ligne = [];
            foreach ($champs as $champ) {
                $valeur = $resultat[$champ];
                $ligne[] = \is_string($valeur) || \is_int($valeur) || \is_float($valeur) ? $valeur : null;
            }
            $lignes[] = [...$ligne, $this->traducteur->trans(true === $resultat['hors_perimetre'] ? 'proximite.export.non' : 'proximite.export.oui')];
        }
        $criteres = $this->criteres($centre, $voisinage, $presente);
        $nom = $this->traducteur->trans('proximite.export.fichier');
        if ($excel) {
            return FichierExcel::reponse("$nom.xlsx",
                new Feuille($this->traducteur->trans('proximite.export.feuille'), $entetes, $lignes),
                new Feuille($this->traducteur->trans('export.feuille.criteres'), [$this->traducteur->trans('proximite.export.critere'), $this->traducteur->trans('proximite.export.valeur')], $criteres),
            );
        }
        // Un CSV n'a qu'un tableau : les critères y sont des colonnes.
        $entetes = [...$entetes, ...array_column($criteres, 0)];
        $lignes = array_map(static fn (array $ligne): array => [...$ligne, ...array_column($criteres, 1)], $lignes);

        return FichierCsv::reponse("$nom.csv", $entetes, $lignes, Langue::from($this->traducteur->getLocale())->separateurCsv());
    }

    public function rayonDefaut(): int
    {
        return (int) round($this->rayonDefautKm * 1000);
    }

    /** Rayon demandé, ou celui par défaut. */
    public function rayon(?int $rayonM): int
    {
        $maximum = (int) round($this->rayonMaximumKm * 1000);
        $rayonM ??= $this->rayonDefaut();
        if ($rayonM < self::RAYON_MINIMUM_M || $rayonM > $maximum) {
            throw new ErreurMetier('proximite.rayon', ['minimum' => self::RAYON_MINIMUM_M, 'maximum' => $maximum]);
        }

        return $rayonM;
    }

    /** Par compte, et non par adresse : c'est lui qui pourrait reconstituer le répertoire par balayage. */
    public function compter(Utilisateur $compte): void
    {
        Debit::compter($this->limiteur, (string) $compte->getId());
    }

    /** @param array<string, mixed> $autres */
    public function noter(ActionAudit $action, Centre $centre, Voisinage $voisinage, array $autres = []): void
    {
        // « Ma position » : l'arrondissement seul ; trois décimales situeraient la personne à 100 m près (docs/13 §8).
        $lieu = TypeCentre::MaPosition === $centre->type
            ? ['arrondissement' => $voisinage->sansPosition['arrondissement'] ?? null]
            : ['latitude' => round($centre->latitude, 3), 'longitude' => round($centre->longitude, 3)];
        $this->journal->noter($action, 'proximite', (string) ($centre->etablissement?->getId() ?? '*'), ['centre' => $centre->type->value, ...$lieu, 'rayon_m' => $voisinage->rayonM, 'resultats' => $voisinage->total, ...$autres]);
    }

    /** @return array{Centre, Voisinage} */
    private function executer(DemandeProximite $demande, Utilisateur $compte): array
    {
        $this->compter($compte);
        $rayon = $this->rayon($demande->rayon_m);
        $centre = $this->centre($demande, $compte);

        return [$centre, $this->recherche->chercher($centre, $rayon, $demande, $compte)];
    }

    private function centre(DemandeProximite $demande, Utilisateur $compte): Centre
    {
        if (TypeCentre::Etablissement !== $demande->centre) {
            return new Centre($demande->centre, (float) $demande->latitude, (float) $demande->longitude);
        }
        $etablissement = $this->em->find(Etablissement::class, (int) $demande->etablissement);
        if (null === $etablissement || !$this->droits->permet($compte, Permission::EtablissementVoir, $etablissement)) {
            throw new ErreurMetier('distance.etablissement_inconnu');
        }
        $position = $etablissement->getPosition() ?? throw new ErreurMetier('distance.sans_position', ['nom' => $etablissement->getNom()]);

        return new Centre($demande->centre, $position['latitude'], $position['longitude'], $etablissement);
    }

    /**
     * @param array{sans_position: array<string, mixed>|null, ...} $presente
     *
     * @return list<array{string, string|int|null}>
     */
    private function criteres(Centre $centre, Voisinage $voisinage, array $presente): array
    {
        $lieu = match ($centre->type) {
            TypeCentre::Etablissement => (string) $centre->etablissement?->getNom(),
            TypeCentre::Point => round($centre->latitude, 6).' ; '.round($centre->longitude, 6),
            TypeCentre::MaPosition => $this->traducteur->trans('proximite.export.ma_position'),
        };
        $t = fn (string $cle): string => $this->traducteur->trans("proximite.export.$cle");
        $nombre = static fn (string $cle): ?int => \is_int($presente['sans_position'][$cle] ?? null) ? $presente['sans_position'][$cle] : null;

        return [
            [$t('centre'), $lieu], [$t('rayon'), $voisinage->rayonM],
            [$t('date'), $this->calendrier->maintenant()->setTimezone(new \DateTimeZone(Calendrier::FUSEAU))->format('Y-m-d H:i')],
            [$t('sans_position_arrondissement'), $nombre('nombre_arrondissement')], [$t('sans_position_departement'), $nombre('nombre_departement')],
        ];
    }
}
