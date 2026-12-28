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
        private Delegation $delegation,
        #[Autowire(param: 'app.administration.lignes_par_page')]
        private int $parPage,
    ) {
    }

    /**
     * @param array<array-key, mixed> $filtres paramètres de l'adresse ; les inconnus sont ignorés
     *
     * @return array{utilisateurs: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function page(array $filtres, Utilisateur $auteur): array
    {
        $requete = $this->em->createQueryBuilder()->select('u')->from(Utilisateur::class, 'u')
            ->orderBy('u.nom')->addOrderBy('u.prenom')->addOrderBy('u.id');
        $this->delegation->filtrer($requete, 'u', $auteur);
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

        return ['utilisateurs' => array_map(fn (Utilisateur $compte): array => $this->presenter($compte, $auteur), $comptes), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** Un compte que l'auteur ne gère pas est introuvable pour lui. */
    public function trouver(int $id, Utilisateur $auteur): Utilisateur
    {
        $compte = $this->em->find(Utilisateur::class, $id);

        return null !== $compte && $this->delegation->voit($auteur, $compte) ? $compte : throw new NotFoundHttpException();
    }

    /** @return array<string, mixed> */
    public function presenter(Utilisateur $compte, Utilisateur $auteur): array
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
            // Rempli : mot de passe provisoire pas encore changé.
            'provisoire_expire_le' => $compte->getMotDePasseProvisoireExpireLe()?->format(\DATE_ATOM),
            // Ce que l'auteur peut faire sur ce compte ; GestionUtilisateurs le vérifie de nouveau.
            'droits' => [
                'modifier' => $this->delegation->peutModifier($auteur, $compte),
                'changer_adresse' => $this->delegation->peutChangerAdresse($auteur, $compte),
                'suspendre' => $this->delegation->peutSuspendre($auteur, $compte),
                'provisoire' => $this->delegation->peutDonnerProvisoire($auteur, $compte),
                'retablir' => $this->delegation->peutRetablir($auteur, $compte),
            ],
        ];
    }

    /** @return array<string, mixed> choix proposés par le formulaire, limités à ce que l'auteur peut accorder */
    public function options(Utilisateur $auteur): array
    {
        $lignes = Role::SuperAdmin === $auteur->getRole() ? null : $auteur->getPerimetres();
        $dansSesDirections = fn (Direction $d): bool => $this->delegation->agitDans($auteur, $d);

        return [
            'roles' => array_column($this->delegation->rolesAttribuables($auteur), 'value'),
            'global_lecture' => null === $lignes || array_any($lignes, static fn (PerimetreUtilisateur $l) => $l->estGlobalLecture()),
            'peut_habiliter' => $this->delegation->peutHabiliter($auteur),
            // Vide : aucune limite. Sinon, chaque ligne accordée doit tenir dans l'une de celles-ci.
            'limites' => null === $lignes ? null : array_map(static fn (PerimetreUtilisateur $l): array => [
                'direction' => $l->getDirection()?->getId(), 'secteur' => $l->getSecteur()?->value, 'branche' => $l->getBranche()?->getId(),
            ], array_values(array_filter($lignes, static fn (PerimetreUtilisateur $l) => !$l->estGlobalLecture()))),
            'secteurs' => array_map(fn (Secteur $s): array => ['code' => $s->value, 'libelle' => $this->traducteur->trans("referentiel.choix.secteur.$s->value")], Secteur::cases()),
            'directions' => array_map($this->lien(...), array_values(array_filter($this->actifs(Direction::class), $dansSesDirections))),
            'branches' => array_map(fn (Branche $b): array => [...$this->lien($b) ?? [], 'direction' => $b->typeEnseignement->direction->getId()], array_values(array_filter($this->actifs(Branche::class), static fn (Branche $b) => $dansSesDirections($b->typeEnseignement->direction)))),
            'unites' => array_map(fn (UniteOrganisationnelle $u): array => [...$this->lien($u) ?? [], 'direction' => $u->direction->getId()], array_values(array_filter($this->actifs(UniteOrganisationnelle::class), static fn (UniteOrganisationnelle $u) => $dansSesDirections($u->direction)))),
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
