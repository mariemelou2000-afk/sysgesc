<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\Acces\Droits;
use App\Acces\FiltrePerimetre;
use App\Acces\Permission;
use App\Audit\ActionAudit;
use App\Audit\Journal;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controle;
use App\CompteEtablissement\Entity\DemandeCompte;
use App\CompteEtablissement\Message\AviserDemandeur;
use App\Fichier\Stockage;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Securite\Invitation;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\MessageBusInterface;

/** File des demandes manuelles, limitée au périmètre de l'agent (US-067, docs/14 §4). */
final readonly class Demandes
{
    public function __construct(
        private EntityManagerInterface $em,
        private FiltrePerimetre $perimetre,
        private Droits $droits,
        private Identification $identification,
        private Inscription $inscription,
        private Invitation $invitation,
        private Stockage $stockage,
        private Journal $journal,
        private Calendrier $calendrier,
        private MessageBusInterface $bus,
        #[Autowire(param: 'app.inscription.demande_expiration_jours')]
        private int $expiration,
        #[Autowire(param: 'app.administration.lignes_par_page')]
        private int $parPage,
    ) {
    }

    /** @return array<string, mixed> en attente, de la plus ancienne à la plus récente ; ou traitées, à l'inverse */
    public function page(Utilisateur $agent, bool $traitees, int $page): array
    {
        $requete = $this->visibles($agent)->andWhere($traitees ? 'd.statut <> :attente' : 'd.statut = :attente')->setParameter('attente', StatutDemande::EnAttente->value);
        $total = (int) (clone $requete)->select('COUNT(d)')->getQuery()->getSingleScalarResult();
        $pages = max(1, (int) ceil($total / $this->parPage));
        $page = max(1, min($pages, $page));
        /** @var list<DemandeCompte> $demandes */
        $demandes = $requete->addSelect('e')->orderBy('d.id', $traitees ? 'DESC' : 'ASC')->setFirstResult(($page - 1) * $this->parPage)->setMaxResults($this->parPage)->getQuery()->getResult();

        return ['demandes' => array_map(self::resumer(...), $demandes), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** Hors du périmètre : introuvable. */
    public function trouver(int $id, Utilisateur $agent): DemandeCompte
    {
        $demande = $this->visibles($agent)->andWhere('d.id = :id')->setParameter('id', $id)->getQuery()->getOneOrNullResult();

        return $demande instanceof DemandeCompte ? $demande : throw new NotFoundHttpException();
    }

    /** @return array<string, mixed> */
    public function presenter(DemandeCompte $demande): array
    {
        // Comparé maintenant : le chef a pu être enregistré depuis la demande.
        $concordance = $this->identification->comparer($demande->saisie());
        $saisie = $demande->saisie();
        $agent = $demande->getTraitePar();
        [$nom, $prenom, $telephone] = $demande->identite();

        return [
            ...self::resumer($demande),
            'eligible' => AccesCompte::estEligible($demande->getEtablissement()),
            'deja_un_compte' => null !== $this->identification->compteOuvert($demande->getEtablissement()),
            'saisie' => array_map(static fn (string $champ): array => ['champ' => $champ, 'valeur' => $saisie->{$champ}, 'concorde' => !\in_array($champ, $concordance->ecarts, true)], ['matricule', 'nom', 'chef', 'reference']),
            'demandeur' => ['nom' => $nom, 'prenom' => $prenom, 'telephone' => $telephone, 'email' => $demande->getDemandeurEmail()],
            'justificatif' => ['nom' => $demande->getNomOriginal(), 'taille' => $demande->getTaille(), 'efface' => $demande->justificatifEfface()],
            'expire_le' => $demande->getCreeLe()->modify("+$this->expiration days")->format(\DATE_ATOM),
            'traite_par' => null === $agent ? null : trim($agent->getPrenom().' '.$agent->getNom()),
            'traite_le' => $demande->getTraiteLe()?->format(\DATE_ATOM),
            'motif' => $demande->getMotif(),
        ];
    }

    public function justificatif(DemandeCompte $demande): Response
    {
        if ($demande->justificatifEfface()) {
            throw new ErreurMetier('demande_compte.justificatif_efface', statut: 410);
        }
        $reponse = $this->stockage->servir($demande->getFichier(), $demande->getNomOriginal(), $demande->getMime());
        $this->journal->noter(ActionAudit::Telechargement, 'demande_compte_etablissement', (string) $demande->getId(), ['etablissement' => $demande->getEtablissement()->getId(), 'empreinte' => $demande->getEmpreinte()]);

        return $reponse;
    }

    /** Vrai si le lien d'activation est parti. S'il n'arrive pas, le mot de passe provisoire se donne depuis le compte (GestionCompte). */
    public function approuver(DemandeCompte $demande, Utilisateur $agent): bool
    {
        $compte = $this->em->wrapInTransaction(function () use ($demande, $agent): Utilisateur {
            // Même verrou que l'inscription en ligne : un seul compte par établissement.
            $etablissement = $demande->getEtablissement();
            $this->em->refresh($etablissement, LockMode::PESSIMISTIC_WRITE);
            $this->droits->exigerSur($agent, Permission::CompteEtablissementGerer, $etablissement);
            $this->exigerEnAttente($demande);
            if (!AccesCompte::estEligible($etablissement)) {
                throw new ErreurMetier('demande_compte.ineligible');
            }
            if (null !== $this->identification->compteOuvert($etablissement)) {
                throw new ErreurMetier('demande_compte.deja_un_compte');
            }
            $compte = $this->inscription->preparer($etablissement, $demande->getDemandeurEmail(), $demande->getLangue(), $demande->identite(), ModeVerification::Manuel, null)
                ?? throw new ErreurMetier('demande_compte.adresse_prise');
            $demande->traiter(StatutDemande::Approuvee, $this->calendrier->maintenant(), $agent);

            return $compte;
        });

        return $this->invitation->envoyer($compte);
    }

    public function rejeter(DemandeCompte $demande, string $motif, Utilisateur $agent): void
    {
        $this->em->wrapInTransaction(function () use ($demande, $motif, $agent): void {
            $this->exigerEnAttente($demande);
            $this->clore($demande, StatutDemande::Rejetee, $agent, Controle::texte($motif));
        });
    }

    /** Pour la tâche planifiée : nombre de demandes expirées. */
    public function expirer(): int
    {
        /** @var list<DemandeCompte> $demandes */
        $demandes = $this->em->createQuery('SELECT d FROM '.DemandeCompte::class.' d WHERE d.statut = :attente AND d.creeLe <= :limite')
            ->setParameter('attente', StatutDemande::EnAttente->value)->setParameter('limite', $this->limite())->getResult();
        $nombre = 0;
        foreach ($demandes as $demande) {
            // Une par une : un agent peut en traiter une au même moment.
            $nombre += $this->em->wrapInTransaction(function () use ($demande): int {
                $this->em->refresh($demande, LockMode::PESSIMISTIC_WRITE);
                if (StatutDemande::EnAttente !== $demande->getStatut()) {
                    return 0;
                }
                $this->clore($demande, StatutDemande::Expiree);

                return 1;
            });
        }

        return $nombre;
    }

    private function clore(DemandeCompte $demande, StatutDemande $statut, ?Utilisateur $agent = null, ?string $motif = null): void
    {
        $demande->traiter($statut, $this->calendrier->maintenant(), $agent, $motif);
        $this->bus->dispatch(new AviserDemandeur((int) $demande->getId()));
    }

    /** Verrouille la demande : deux agents ne la traitent pas ensemble. */
    private function exigerEnAttente(DemandeCompte $demande): void
    {
        $this->em->refresh($demande, LockMode::PESSIMISTIC_WRITE);
        if (StatutDemande::EnAttente !== $demande->getStatut() || $demande->getCreeLe() <= $this->limite()) {
            throw new ErreurMetier('demande_compte.deja_traitee', statut: 409);
        }
    }

    private function limite(): \DateTimeImmutable
    {
        return $this->calendrier->maintenant()->modify("-$this->expiration days");
    }

    private function visibles(Utilisateur $agent): QueryBuilder
    {
        $requete = $this->em->createQueryBuilder()->select('d')->from(DemandeCompte::class, 'd')->join('d.etablissement', 'e');
        $this->perimetre->appliquer($requete, 'e', $agent, Permission::CompteEtablissementGerer);

        return $requete;
    }

    /** @return array<string, mixed> */
    private static function resumer(DemandeCompte $demande): array
    {
        $e = $demande->getEtablissement();

        return [
            'id' => $demande->getId(),
            'statut' => $demande->getStatut()->value,
            'cree_le' => $demande->getCreeLe()->format(\DATE_ATOM),
            'etablissement' => ['id' => $e->getId(), 'nom' => $e->getNom(), 'matricule' => $e->getMatricule()],
        ];
    }
}
