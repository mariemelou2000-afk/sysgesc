<?php

declare(strict_types=1);

namespace App\Referentiel;

use App\Commun\Langue\Libelleur;
use App\Referentiel\Catalogue\Champ;
use App\Referentiel\Catalogue\Definition;
use App\Referentiel\Catalogue\TypeChamp;
use App\Referentiel\Dto\ChoixListe;
use App\Referentiel\Dto\DescriptionListe;
use App\Referentiel\Dto\ElementListe;
use App\Referentiel\Dto\PageListe;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Usage\Usages;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Listes de l'administration : description, recherche, filtres et présentation. */
final readonly class LectureReferentiels
{
    public function __construct(
        private EntityManagerInterface $em,
        private Usages $usages,
        private Libelleur $libelleur,
        private TranslatorInterface $traducteur,
        #[Autowire(param: 'app.administration.lignes_par_page')]
        private int $parPage,
    ) {
    }

    public function decrire(Definition $liste): DescriptionListe
    {
        /** @var array{nombre: int, a_verifier: int|string|null, sans_traduction: int|string|null} $nombres */
        $nombres = $this->accessibles($liste)->select(
            'COUNT(e) AS nombre',
            'SUM(CASE WHEN e.aVerifier = TRUE THEN 1 ELSE 0 END) AS a_verifier',
            "SUM(CASE WHEN e.libelleEn IS NULL OR e.libelleEn = '' THEN 1 ELSE 0 END) AS sans_traduction",
        )->getQuery()->getSingleResult();

        return new DescriptionListe(
            $liste->nom,
            $this->traducteur->trans("referentiel.liste.$liste->nom"),
            $liste->groupe,
            $this->traducteur->trans("referentiel.groupe.$liste->groupe"),
            $nombres['nombre'],
            (int) $nombres['a_verifier'],
            (int) $nombres['sans_traduction'],
            array_map($this->decrireChamp(...), array_values($liste->champs)),
            !$liste->fermee,
        );
    }

    /** @param array<array-key, mixed> $filtres paramètres de l'adresse ; les inconnus sont ignorés */
    public function page(Definition $liste, array $filtres): PageListe
    {
        $requete = $this->ordonnee($liste);
        $this->filtrer($requete, $liste, array_filter($filtres, is_string(...)));

        $total = \count(new Paginator($requete, fetchJoinCollection: false));
        $pages = max(1, (int) ceil($total / $this->parPage));
        $page = filter_var($filtres['page'] ?? 1, \FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1]]);
        $page = min($pages, $page);
        /** @var list<Referentiel> $elements */
        $elements = $requete->setFirstResult(($page - 1) * $this->parPage)->setMaxResults($this->parPage)->getQuery()->getResult();

        return new PageListe($this->decrire($liste), $this->presenter($liste, $elements), $total, $page, $pages);
    }

    /** @return list<ChoixListe> */
    public function choix(Definition $liste): array
    {
        /** @var list<Referentiel> $elements */
        $elements = $this->ordonnee($liste)->getQuery()->getResult();

        return array_map(fn (Referentiel $e): ChoixListe => new ChoixListe(
            (int) $e->getId(),
            $e->getCode(),
            $this->libelleur->libelle($e),
            $e->estActif(),
        ), $elements);
    }

    public function trouver(Definition $liste, int $id): Referentiel
    {
        $element = $this->em->find($liste->classe, $id);

        return null !== $element && ($liste->limite?->contient($element) ?? true) ? $element : throw new NotFoundHttpException();
    }

    /**
     * @param list<Referentiel> $elements
     *
     * @return list<ElementListe>
     */
    public function presenter(Definition $liste, array $elements): array
    {
        $meta = $this->em->getClassMetadata($liste->classe);
        $usages = $this->usages->compter($liste->classe, $elements);

        return array_map(function (Referentiel $e) use ($liste, $meta, $usages): ElementListe {
            $utilisations = $usages[(int) $e->getId()] ?? 0;
            $libre = !$e->estInitial() && 0 === $utilisations;

            return new ElementListe(
                (int) $e->getId(),
                $e->getCode(),
                $this->libelleur->libelle($e),
                $e->getLibelleFr(),
                $e->getLibelleEn(),
                $this->libelleur->traductionManquante($e),
                $e->estActif(),
                $e->estAVerifier(),
                $e->getNote(),
                $e->estInitial(),
                $utilisations,
                $libre,
                $libre,
                array_map(fn (Champ $champ): mixed => $this->valeur($meta->getFieldValue($e, $champ->propriete)), $liste->champs),
            );
        }, $elements);
    }

    /** @return array<string, mixed> */
    private function decrireChamp(Champ $champ): array
    {
        $choix = [];
        foreach (null === $champ->enumeration ? [] : $champ->enumeration::cases() as $cas) {
            $choix[] = ['code' => $cas->value, 'libelle' => $this->traducteur->trans("referentiel.choix.$champ->nom.$cas->value")];
        }

        return [
            'nom' => $champ->nom,
            'libelle' => $this->traducteur->trans("referentiel.champ.$champ->nom"),
            'type' => $champ->type->value,
            'requis' => $champ->requis,
            'longueur' => $champ->longueur,
            'liste' => $champ->liste,
            'choix' => $choix,
        ];
    }

    private function valeur(mixed $valeur): mixed
    {
        return match (true) {
            $valeur instanceof Referentiel => $this->lien($valeur),
            $valeur instanceof \BackedEnum => $valeur->value,
            is_iterable($valeur) => array_map($this->valeur(...), iterator_to_array($valeur, false)),
            default => $valeur,
        };
    }

    /** @return array{id: int, code: string, libelle: string} */
    private function lien(Referentiel $element): array
    {
        return ['id' => (int) $element->getId(), 'code' => $element->getCode(), 'libelle' => $this->libelleur->libelle($element)];
    }

    /** Point de départ de toute requête sur une liste. */
    private function accessibles(Definition $liste): QueryBuilder
    {
        $requete = $this->em->createQueryBuilder()->select('e')->from($liste->classe, 'e');
        $liste->limite?->filtrer($requete, $liste->classe);

        return $requete;
    }

    private function ordonnee(Definition $liste): QueryBuilder
    {
        $requete = $this->accessibles($liste);
        foreach ($liste->portee as $propriete) {
            if (TypeChamp::Lien === $liste->champ($propriete)->type) {
                $requete->leftJoin("e.$propriete", $propriete)->addSelect($propriete)
                    ->addOrderBy("$propriete.rang")->addOrderBy("$propriete.id");
            } else {
                $requete->addOrderBy("e.$propriete");
            }
        }

        return $requete->addOrderBy('e.rang')->addOrderBy('e.id');
    }

    /** @param array<array-key, string> $filtres */
    private function filtrer(QueryBuilder $requete, Definition $liste, array $filtres): void
    {
        $recherche = trim($filtres['recherche'] ?? '');
        if ('' !== $recherche) {
            $conditions = ['e.code LIKE :recherche', 'e.libelleFr LIKE :recherche', 'e.libelleEn LIKE :recherche'];
            foreach ($liste->champs as $champ) {
                if (TypeChamp::Texte === $champ->type) {
                    $conditions[] = "e.$champ->propriete LIKE :recherche";
                }
            }
            $requete->andWhere(implode(' OR ', $conditions))->setParameter('recherche', '%'.addcslashes($recherche, '%_\\').'%');
        }
        if (\in_array($filtres['actif'] ?? '', ['oui', 'non'], true)) {
            $requete->andWhere('e.actif = :actif')->setParameter('actif', 'oui' === $filtres['actif']);
        }
        if ('oui' === ($filtres['a_verifier'] ?? '')) {
            $requete->andWhere('e.aVerifier = TRUE');
        }
        if ('oui' === ($filtres['traduction_manquante'] ?? '')) {
            $requete->andWhere("e.libelleEn IS NULL OR e.libelleEn = ''");
        }
        foreach ($liste->champs as $champ) {
            $id = $filtres[$champ->nom] ?? '';
            if (ctype_digit($id) && null !== $champ->liste) {
                $parametre = "lien_$champ->nom";
                $requete->andWhere(TypeChamp::Liens === $champ->type ? ":$parametre MEMBER OF e.$champ->propriete" : "e.$champ->propriete = :$parametre")
                    ->setParameter($parametre, (int) $id);
            }
        }
    }
}
