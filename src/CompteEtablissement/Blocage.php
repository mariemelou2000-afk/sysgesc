<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\TachesApresReponse;
use App\CompteEtablissement\Entity\TentativeInscription;
use App\Etablissement\Entity\Etablissement;
use App\Notification\Evenement;
use App\Notification\Notifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Journal des tentatives (RG-129) et blocage d'un matricule après des échecs répétés (docs/14 §8).
 * Un matricule inconnu se bloque comme un autre : la réponse n'apprend rien (RG-124).
 */
final readonly class Blocage
{
    private const string DEBUT = 'blocage';
    private const string DUREE = '-1 hour';

    public function __construct(
        private EntityManagerInterface $em,
        private Calendrier $calendrier,
        private RequestStack $requetes,
        private TachesApresReponse $taches,
        private Notifier $notifier,
        #[Autowire(param: 'app.inscription.echecs_max_par_matricule_heure')]
        private int $echecsPermis,
    ) {
    }

    public function noter(string $matricule, ResultatTentative $resultat, ?string $cause = null): void
    {
        $this->em->persist(new TentativeInscription($matricule, $this->requetes->getMainRequest()?->getClientIp(), $resultat, $cause, $this->calendrier->maintenant()));
        $this->em->flush();
    }

    public function exigerLibre(string $matricule): void
    {
        if (null !== $this->debut($matricule)) {
            $this->noter($matricule, ResultatTentative::Limite);
            throw self::refus();
        }
    }

    /** Un échec de plus que permis en une heure : blocage, et alerte aux agents si l'établissement existe. */
    public function noterEchec(Concordance $concordance): void
    {
        $this->noter($concordance->matricule, $concordance->resultat(), $concordance->cause());
        $echecs = (int) $this->em->createQueryBuilder()->select('COUNT(t.id)')->from(TentativeInscription::class, 't')
            ->where('t.matriculeSaisi = :matricule AND t.creeLe > :depuis AND t.resultat IN (:echecs)')
            ->setParameter('matricule', TentativeInscription::reduire($concordance->matricule))->setParameter('depuis', $this->calendrier->maintenant()->modify(self::DUREE))
            ->setParameter('echecs', [ResultatTentative::EchecIdentification, ResultatTentative::Ineligible])
            ->getQuery()->getSingleScalarResult();
        if ($echecs <= $this->echecsPermis) {
            return;
        }
        $this->noter($concordance->matricule, ResultatTentative::Limite, self::DEBUT);
        if (null !== $etablissement = $concordance->etablissement) {
            // Après la réponse : sa durée ne dit pas que le matricule existe.
            $this->taches->ajouter(fn () => $this->alerter($etablissement));
        }
        throw self::refus();
    }

    private function alerter(Etablissement $e): void
    {
        $this->notifier->notifierPerimetre(
            new Evenement('INSCRIPTION_SUSPECTE', ['nom' => $e->getNom(), 'matricule' => (string) $e->getMatricule()], '/etablissements/'.$e->getId().'/compte', 'etablissement', $e->getId()),
            $e,
        );
    }

    private function debut(string $matricule): ?TentativeInscription
    {
        $blocages = $this->em->createQueryBuilder()->select('t')->from(TentativeInscription::class, 't')
            ->where('t.matriculeSaisi = :matricule AND t.creeLe > :depuis AND t.resultat = :limite AND t.cause = :debut')
            ->setParameter('matricule', TentativeInscription::reduire($matricule))->setParameter('depuis', $this->calendrier->maintenant()->modify(self::DUREE))
            ->setParameter('limite', ResultatTentative::Limite)->setParameter('debut', self::DEBUT)
            ->setMaxResults(1)->getQuery()->getOneOrNullResult();

        return $blocages instanceof TentativeInscription ? $blocages : null;
    }

    private static function refus(): ErreurMetier
    {
        return new ErreurMetier('inscription.bloquee', statut: 429);
    }
}
