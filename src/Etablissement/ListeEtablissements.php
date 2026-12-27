<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Acces\Droits;
use App\Acces\FiltrePerimetre;
use App\Acces\Permission;
use App\Audit\ActionAudit;
use App\Audit\Journal;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Export\FichierCsv;
use App\Commun\Export\FichierExcel;
use App\Commun\Langue\Libelleur;
use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\Departement;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\ModeFonctionnement;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Regime;
use App\Referentiel\Entity\Region;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\Zone;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Liste, filtres et export des établissements, toujours limités en base au périmètre du compte (US-038). */
final readonly class ListeEtablissements
{
    /** Filtre de l'adresse => champ comparé à l'identifiant reçu. */
    private const array FILTRES = [
        'region' => 'd.region', 'departement' => 'a.departement', 'arrondissement' => 'e.arrondissement',
        'type_enseignement' => 'e.typeEnseignement', 'ordre' => 'e.ordre', 'sous_systeme' => 'e.sousSysteme', 'statut' => 'e.statut',
    ];
    /** Colonne de l'export => champ. Aucune donnée personnelle (docs/12, 27/12/2026). */
    private const array TEXTES = ['matricule' => 'e.matricule', 'nom' => 'e.nom', 'ville' => 'e.ville'];
    /** Colonne de l'export => liste et champ. */
    private const array LIBELLES = [
        'direction' => [Direction::class, 'e.directionCourante'],
        'type_enseignement' => [TypeEnseignement::class, 'e.typeEnseignement'],
        'branche' => [Branche::class, 'e.branche'],
        'ordre' => [Ordre::class, 'e.ordre'],
        'sous_systeme' => [SousSysteme::class, 'e.sousSysteme'],
        'cycle' => [Cycle::class, 'e.cycle'],
        'mode_fonctionnement' => [ModeFonctionnement::class, 'e.modeFonctionnement'],
        'regime' => [Regime::class, 'e.regime'],
        'region' => [Region::class, 'd.region'],
        'departement' => [Departement::class, 'a.departement'],
        'arrondissement' => [Arrondissement::class, 'e.arrondissement'],
        'zone' => [Zone::class, 'e.zone'],
        'statut' => [StatutEtablissement::class, 'e.statut'],
    ];
    private const array COLONNES = [
        'matricule', 'nom', 'direction', 'type_enseignement', 'branche', 'ordre', 'sous_systeme', 'cycle', 'mode_fonctionnement',
        'regime', 'region', 'departement', 'arrondissement', 'zone', 'ville', 'statut', 'statut_depuis',
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private Droits $droits,
        private FiltrePerimetre $perimetre,
        private Liens $liens,
        private Libelleur $libelleur,
        private TranslatorInterface $traducteur,
        private Journal $journal,
        #[Autowire(param: 'app.administration.lignes_par_page')]
        private int $parPage,
        #[Autowire(param: 'app.export.excel_lignes_maximum')]
        private int $excelMaximum,
    ) {
    }

    /**
     * @param array<array-key, mixed> $filtres paramètres de l'adresse ; les inconnus sont ignorés
     *
     * @return array<string, mixed>
     */
    public function page(array $filtres, Utilisateur $compte): array
    {
        $this->droits->exiger($compte, Permission::EtablissementVoir);
        $requete = $this->requete($this->utiles($filtres), $compte, Permission::EtablissementVoir);
        $total = $this->compter($requete);
        $pages = max(1, (int) ceil($total / $this->parPage));
        $page = min($pages, filter_var($filtres['page'] ?? 1, \FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1]]));
        /** @var list<Etablissement> $trouves */
        $trouves = $requete->addSelect('a', 'd')->setFirstResult(($page - 1) * $this->parPage)->setMaxResults($this->parPage)->getQuery()->getResult();

        return [
            'etablissements' => array_map(fn (Etablissement $e): array => [
                'id' => $e->getId(),
                'nom' => $e->getNom(),
                'matricule' => $e->getMatricule(),
                'statut_dossier' => $e->getStatutDossier()->value,
                'type_enseignement' => $this->liens->lien($e->getTypeEnseignement()),
                'ordre' => $this->liens->lien($e->getOrdre()),
                'arrondissement' => $this->liens->lien($e->arrondissement),
                'region' => $this->liens->lien($e->arrondissement?->departement->region),
                'statut' => $this->liens->lien($e->getStatut()),
            ], $trouves),
            'total' => $total, 'page' => $page, 'pages' => $pages,
        ];
    }

    /** @return array<string, mixed> choix des filtres ; un élément désactivé reste cherchable */
    public function filtres(Utilisateur $compte): array
    {
        $this->droits->exiger($compte, Permission::EtablissementVoir);

        return [
            'types_enseignement' => $this->choix(TypeEnseignement::class),
            'ordres' => $this->choix(Ordre::class),
            'sous_systemes' => $this->choix(SousSysteme::class),
            'statuts' => $this->choix(StatutEtablissement::class),
            'statuts_dossier' => array_column(StatutDossier::cases(), 'value'),
            'excel_maximum' => $this->excelMaximum,
        ];
    }

    /** @param array<array-key, mixed> $filtres les mêmes que pour la liste */
    public function exporter(array $filtres, bool $excel, Utilisateur $compte): Response
    {
        $this->droits->exiger($compte, Permission::EtablissementExporter);
        $filtres = $this->utiles($filtres);
        $requete = $this->requete($filtres, $compte, Permission::EtablissementExporter);
        $total = $this->compter($requete);
        if ($excel && $total > $this->excelMaximum) {
            throw new ErreurMetier('etablissement.export_excel_trop_grand', ['nombre' => $total, 'maximum' => $this->excelMaximum]);
        }
        $entetes = array_map(fn (string $c): string => $this->traducteur->trans("etablissement.colonne.$c"), self::COLONNES);
        $nom = $this->traducteur->trans('etablissement.fichier_export');
        $reponse = $excel
            ? FichierExcel::reponse("$nom.xlsx", $entetes, $this->lignes($requete))
            : FichierCsv::reponse("$nom.csv", $entetes, $this->lignes($requete));
        $this->journal->noter(ActionAudit::Export, 'etablissement', '*', ['format' => $excel ? 'xlsx' : 'csv', 'lignes' => $total, 'filtres' => $filtres]);

        return $reponse;
    }

    /**
     * Des valeurs simples, sans construire les fiches : la mémoire ne dépend pas du nombre de lignes.
     *
     * @return iterable<list<string>>
     */
    private function lignes(QueryBuilder $requete): iterable
    {
        $requete->select('e.statutDepuis AS statut_depuis');
        foreach (self::TEXTES as $colonne => $champ) {
            $requete->addSelect("$champ AS $colonne");
        }
        $libelles = [];
        foreach (self::LIBELLES as $colonne => [$classe, $champ]) {
            $requete->addSelect("IDENTITY($champ) AS $colonne");
            foreach ($this->em->getRepository($classe)->findAll() as $element) {
                $libelles[$colonne][$element->getId()] = $this->libelleur->libelle($element);
            }
        }
        /** @var array<string, int|string|\DateTimeInterface|null> $ligne */
        foreach ($requete->getQuery()->toIterable(hydrationMode: AbstractQuery::HYDRATE_SCALAR) as $ligne) {
            yield array_map(static function (string $colonne) use ($ligne, $libelles): string {
                $valeur = $ligne[$colonne];

                return match (true) {
                    null === $valeur => '',
                    $valeur instanceof \DateTimeInterface => $valeur->format('Y-m-d'),
                    isset(self::LIBELLES[$colonne]) => $libelles[$colonne][$valeur] ?? '',
                    default => (string) $valeur,
                };
            }, self::COLONNES);
        }
    }

    /**
     * @param array<array-key, mixed> $filtres
     *
     * @return array<string, string> filtres connus et remplis
     */
    private function utiles(array $filtres): array
    {
        $utiles = [];
        foreach (['recherche', 'statut_dossier', 'a_valider', ...array_keys(self::FILTRES)] as $nom) {
            $valeur = $filtres[$nom] ?? null;
            if (\is_string($valeur) && '' !== trim($valeur)) {
                $utiles[$nom] = trim($valeur);
            }
        }

        return $utiles;
    }

    /** @param array<string, string> $filtres */
    private function requete(array $filtres, Utilisateur $compte, Permission $permission): QueryBuilder
    {
        if (isset($filtres['a_valider'])) {
            // Là où le compte valide, et non partout où il lit (US-044).
            $filtres['statut_dossier'] = StatutDossier::AValider->value;
            $permission = Permission::ImmatriculationValider;
        }
        $requete = $this->em->createQueryBuilder()->select('e')->from(Etablissement::class, 'e')
            ->leftJoin('e.arrondissement', 'a')->leftJoin('a.departement', 'd')
            ->orderBy('e.nom')->addOrderBy('e.id');
        $this->perimetre->appliquer($requete, 'e', $compte, $permission);

        // Chaque mot doit figurer dans le nom ou le matricule, dans n'importe quel ordre.
        $mots = preg_split('/\s+/u', mb_substr($filtres['recherche'] ?? '', 0, 100), flags: \PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($mots as $rang => $mot) {
            $requete->andWhere("e.nom LIKE :mot_$rang OR e.matricule LIKE :mot_$rang")->setParameter("mot_$rang", '%'.addcslashes($mot, '%_\\').'%');
        }
        foreach (self::FILTRES as $nom => $champ) {
            if (isset($filtres[$nom])) {
                // Une valeur inconnue ne trouve rien, plutôt que d'élargir la liste.
                $requete->andWhere("$champ = :$nom")->setParameter($nom, ctype_digit($filtres[$nom]) ? (int) $filtres[$nom] : 0);
            }
        }

        if (isset($filtres['statut_dossier'])) {
            $requete->andWhere('e.statutDossier = :statut_dossier')->setParameter('statut_dossier', $filtres['statut_dossier']);
        }

        return $requete;
    }

    private function compter(QueryBuilder $requete): int
    {
        return (int) (clone $requete)->select('COUNT(e.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
    }

    /**
     * @param class-string<Referentiel> $classe
     *
     * @return list<array{id: int|null, code: string, libelle: string}>
     */
    private function choix(string $classe): array
    {
        return array_map($this->liens->lien(...), $this->em->getRepository($classe)->findBy([], ['rang' => 'ASC', 'id' => 'ASC']));
    }
}
