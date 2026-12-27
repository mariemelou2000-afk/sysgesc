<?php

declare(strict_types=1);

namespace App\Utilisateur;

use App\Commun\Langue\Libelleur;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\UniteOrganisationnelle;
use App\Referentiel\Secteur;
use App\Utilisateur\Entity\PerimetreUtilisateur;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Comptes affichés dans l'administration : recherche, filtres et présentation. */
final readonly class LectureUtilisateurs
{
    /** Filtre « état » : conditions sur le compte. */
    private const array ETATS = [
        'ACTIF' => 'u.actif = TRUE AND u.suspenduManuellement = FALSE',
        'SUSPENDU' => 'u.actif = TRUE AND u.suspenduManuellement = TRUE',
        'DESACTIVE' => 'u.actif = FALSE',
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private Libelleur $libelleur,
        private TranslatorInterface $traducteur,
        #[Autowire(param: 'app.administration.lignes_par_page')]
        private int $parPage,
    ) {
    }

    /**
     * @param array<array-key, mixed> $filtres paramètres de l'adresse ; les inconnus sont ignorés
     *
     * @return array{utilisateurs: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function page(array $filtres): array
    {
        $requete = $this->em->createQueryBuilder()->select('u')->from(Utilisateur::class, 'u')
            ->orderBy('u.nom')->addOrderBy('u.prenom')->addOrderBy('u.id');
        $this->filtrer($requete, array_filter($filtres, is_string(...)));

        $total = \count(new Paginator($requete, fetchJoinCollection: false));
        $pages = max(1, (int) ceil($total / $this->parPage));
        $page = min($pages, filter_var($filtres['page'] ?? 1, \FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1]]));
        /** @var list<Utilisateur> $comptes */
        $comptes = $requete->setFirstResult(($page - 1) * $this->parPage)->setMaxResults($this->parPage)->getQuery()->getResult();
        if ([] !== $comptes) { // Toutes les lignes de périmètre en une requête.
            $this->em->createQuery('SELECT u, p FROM '.Utilisateur::class.' u LEFT JOIN u.perimetres p WHERE u IN (:comptes)')
                ->setParameter('comptes', $comptes)->getResult();
        }

        return ['utilisateurs' => array_map($this->presenter(...), $comptes), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public function trouver(int $id): Utilisateur
    {
        return $this->em->find(Utilisateur::class, $id) ?? throw new NotFoundHttpException();
    }

    /** @return array<string, mixed> */
    public function presenter(Utilisateur $compte): array
    {
        return [
            'id' => $compte->getId(),
            'email' => $compte->getEmail(),
            'nom' => $compte->getNom(),
            'prenom' => $compte->getPrenom(),
            'telephone' => $compte->getTelephone(),
            'langue' => $compte->getLangue()->value,
            'role' => $compte->getRole()->value,
            'peut_deleguer' => $compte->peutDeleguer(),
            'peut_gerer_referentiels' => $compte->peutGererReferentiels(),
            'unite' => $this->lien($compte->getUnite()),
            'perimetres' => array_map(fn (PerimetreUtilisateur $ligne): array => [
                'direction' => $this->lien($ligne->getDirection()),
                'secteur' => $ligne->getSecteur()?->value,
                'branche' => $this->lien($ligne->getBranche()),
                'global_lecture' => $ligne->estGlobalLecture(),
            ], $compte->getPerimetres()),
            'etat' => match (true) {
                !$compte->estActif() => 'DESACTIVE',
                $compte->estSuspendu() => 'SUSPENDU',
                default => 'ACTIF',
            },
            'motif_suspension' => $compte->getMotifSuspension(),
            'cree_par' => $compte->getCreePar()?->getEmail(),
            'cree_le' => $compte->getCreeLe()->format(\DATE_ATOM),
            'derniere_connexion_le' => $compte->getDerniereConnexionLe()?->format(\DATE_ATOM),
        ];
    }

    /** @return array<string, mixed> choix proposés par le formulaire */
    public function options(): array
    {
        return [
            'roles' => array_column(GestionUtilisateurs::ROLES, 'value'),
            'global_lecture' => true,
            'secteurs' => array_map(fn (Secteur $s): array => ['code' => $s->value, 'libelle' => $this->traducteur->trans("referentiel.choix.secteur.$s->value")], Secteur::cases()),
            'directions' => array_map($this->lien(...), $this->actifs(Direction::class)),
            'branches' => array_map(fn (Branche $b): array => [...$this->lien($b) ?? [], 'direction' => $b->typeEnseignement->direction->getId()], $this->actifs(Branche::class)),
            'unites' => array_map(fn (UniteOrganisationnelle $u): array => [...$this->lien($u) ?? [], 'direction' => $u->direction->getId()], $this->actifs(UniteOrganisationnelle::class)),
        ];
    }

    /** @param array<array-key, string> $filtres */
    private function filtrer(QueryBuilder $requete, array $filtres): void
    {
        $recherche = trim($filtres['recherche'] ?? '');
        if ('' !== $recherche) {
            $requete->andWhere("u.nom LIKE :recherche OR u.prenom LIKE :recherche OR u.email LIKE :recherche OR CONCAT(COALESCE(u.prenom, ''), ' ', u.nom) LIKE :recherche")
                ->setParameter('recherche', '%'.addcslashes($recherche, '%_\\').'%');
        }
        $role = Role::tryFrom($filtres['role'] ?? '');
        if (null !== $role) {
            $requete->andWhere('u.role = :role')->setParameter('role', $role->value);
        }
        $etat = self::ETATS[$filtres['etat'] ?? ''] ?? null;
        if (null !== $etat) {
            $requete->andWhere($etat);
        }
        if (ctype_digit($filtres['direction'] ?? '')) {
            $requete->andWhere('EXISTS (SELECT f.id FROM '.PerimetreUtilisateur::class.' f WHERE f.utilisateur = u AND f.direction = :direction)')
                ->setParameter('direction', (int) $filtres['direction']);
        }
    }

    /**
     * @template T of Referentiel
     *
     * @param class-string<T> $classe
     *
     * @return list<T>
     */
    private function actifs(string $classe): array
    {
        return $this->em->getRepository($classe)->findBy(['actif' => true], ['rang' => 'ASC', 'id' => 'ASC']);
    }

    /** @return array{id: int|null, code: string, libelle: string}|null */
    private function lien(?Referentiel $element): ?array
    {
        return null === $element ? null : ['id' => $element->getId(), 'code' => $element->getCode(), 'libelle' => $this->libelleur->libelle($element)];
    }
}
