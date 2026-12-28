<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Acces\Droits;
use App\Acces\FiltrePerimetre;
use App\Acces\Permission;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\StatutDossier;
use App\Recherche\Champ\Champ;
use App\Recherche\Dto\DemandeRecherche;
use App\Recherche\Requete\Colonnes;
use App\Recherche\Requete\Criteres;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Recherche dans le répertoire (US-091), toujours limitée en base au périmètre du compte. */
final readonly class RechercheEtablissements
{
    /** @param non-empty-list<int> $parPage choix possibles, le premier par défaut */
    public function __construct(
        private EntityManagerInterface $em,
        private Droits $droits,
        private FiltrePerimetre $perimetre,
        private Criteres $criteres,
        private Colonnes $colonnes,
        private ChoixColonnes $choix,
        #[Autowire(param: 'app.recherche.lignes_par_page')]
        private array $parPage,
    ) {
    }

    /** @return array{colonnes: list<array<string, string>>, lignes: list<array<string, mixed>>, total: int, page: int, pages: int, par_page: int} */
    public function page(DemandeRecherche $demande, Utilisateur $compte): array
    {
        $this->droits->exiger($compte, Permission::EtablissementVoir);
        $colonnes = null === $demande->colonnes ? $this->choix->choisies($compte) : $this->colonnes->choisir($demande->colonnes, $compte);
        $tri = $this->colonnes->choisir([$demande->tri], $compte)[0];
        $requete = $this->requete($demande, $compte, Permission::EtablissementVoir);
        $parPage = \in_array($demande->par_page, $this->parPage, true) ? $demande->par_page : $this->parPage[0];
        $triee = clone $requete;
        $this->colonnes->trier($triee, $tri, $demande->decroissant);
        // Une page incomplète dit le total : inutile de refaire toute la recherche pour compter.
        $page = $demande->page;
        $ids = $this->ids($triee, $page, $parPage);
        $total = [] !== $ids && \count($ids) < $parPage || 1 === $page && [] === $ids ? ($page - 1) * $parPage + \count($ids) : $this->compter($requete);
        $pages = max(1, (int) ceil($total / $parPage));
        if ($page > $pages) {
            $page = $pages;
            $ids = $this->ids($triee, $page, $parPage);
        }
        $lues = $this->lire($ids, $colonnes);
        $presenter = $this->colonnes->presenter($colonnes);

        return [
            'colonnes' => $this->colonnes->decrire($colonnes),
            'lignes' => array_map(static fn (array $l): array => [
                'id' => $l['id'], 'nom' => $l['nom'], 'matricule' => $l['matricule'], 'statut_dossier' => $l['statut_dossier']->value, 'valeurs' => $presenter($l),
            ], $lues),
            'total' => $total, 'page' => $page, 'pages' => $pages, 'par_page' => $parPage,
        ];
    }

    /**
     * Toutes les lignes, lues une à une : la mémoire ne dépend pas de leur nombre.
     *
     * @param list<Champ> $colonnes
     *
     * @return iterable<array<string, string|int|null>> par code de colonne
     */
    public function lignes(DemandeRecherche $demande, array $colonnes, Utilisateur $compte, Permission $permission): iterable
    {
        $requete = $this->requete($demande, $compte, $permission);
        $this->colonnes->trier($requete, $this->colonnes->choisir([$demande->tri], $compte)[0], $demande->decroissant);
        $this->colonnes->lire($requete, $colonnes);
        $presenter = $this->colonnes->presenter($colonnes);
        /** @var array<string, mixed> $ligne */
        foreach ($requete->getQuery()->toIterable(hydrationMode: AbstractQuery::HYDRATE_SCALAR) as $ligne) {
            yield $presenter($ligne);
        }
    }

    /** @return list<int> */
    private function ids(QueryBuilder $requete, int $page, int $parPage): array
    {
        /** @var list<array{id: int}> $lues */
        $lues = (clone $requete)->setFirstResult(($page - 1) * $parPage)->setMaxResults($parPage)->getQuery()->getArrayResult();

        return array_column($lues, 'id');
    }

    /**
     * Colonnes lues pour ces seules lignes : certaines sont longues à calculer.
     *
     * @param list<int>   $ids      dans l'ordre voulu, déjà limités au périmètre
     * @param list<Champ> $colonnes
     *
     * @return list<array{id: int, nom: string, matricule: string|null, statut_dossier: StatutDossier}>
     */
    private function lire(array $ids, array $colonnes): array
    {
        if ([] === $ids) {
            return [];
        }
        $requete = $this->base()->select('e.id AS id', 'e.nom AS nom', 'e.matricule AS matricule', 'e.statutDossier AS statut_dossier')
            ->where('e.id IN (:ids)')->setParameter('ids', $ids);
        $this->colonnes->lire($requete, $colonnes);
        /** @var list<array{id: int, nom: string, matricule: string|null, statut_dossier: StatutDossier}> $lues */
        $lues = $requete->getQuery()->getArrayResult();
        $rangs = array_flip($ids);
        usort($lues, static fn (array $a, array $b): int => $rangs[$a['id']] <=> $rangs[$b['id']]);

        return $lues;
    }

    private function base(): QueryBuilder
    {
        return $this->em->createQueryBuilder()->select('e.id AS id')->from(Etablissement::class, 'e')
            ->join('e.ordre', 'o')->leftJoin('e.arrondissement', 'a')->leftJoin('a.departement', 'd');
    }

    /**
     * Établissements qui répondent à la demande et que ce compte peut lire avec cette permission.
     * Alias : e, a (arrondissement), d (département), o (ordre).
     */
    public function requete(DemandeRecherche $demande, Utilisateur $compte, Permission $permission): QueryBuilder
    {
        $requete = $this->base();
        $this->perimetre->appliquer($requete, 'e', $compte, $permission);
        if ($demande->a_valider) {
            // Là où le compte valide, et non partout où il lit (US-044).
            $this->perimetre->appliquer($requete, 'e', $compte, Permission::ImmatriculationValider, 'valideur');
            $requete->andWhere('e.statutDossier = :a_valider')->setParameter('a_valider', StatutDossier::AValider->value);
        }
        if (null !== $demande->selection) {
            $requete->andWhere('e.id IN (:selection)')->setParameter('selection', $demande->selection);
        }
        // Chaque mot doit figurer dans le nom, le matricule ou la ville, dans n'importe quel ordre.
        foreach (preg_split('/\s+/u', $demande->recherche, flags: \PREG_SPLIT_NO_EMPTY) ?: [] as $rang => $mot) {
            $requete->andWhere("e.nom LIKE :mot_$rang OR e.matricule LIKE :mot_$rang OR e.ville LIKE :mot_$rang")
                ->setParameter("mot_$rang", '%'.addcslashes($mot, '%_\\').'%');
        }
        if (null !== $demande->filtre) {
            $this->criteres->appliquer($requete, $demande->filtre, $compte);
        }

        return $requete;
    }

    public function compter(QueryBuilder $requete): int
    {
        return (int) (clone $requete)->select('COUNT(e.id)')->getQuery()->getSingleScalarResult();
    }
}
