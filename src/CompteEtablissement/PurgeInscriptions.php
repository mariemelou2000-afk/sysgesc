<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\Commun\Calendrier;
use App\CompteEtablissement\Entity\CodeVerification;
use App\CompteEtablissement\Entity\DemandeCompte;
use App\CompteEtablissement\Entity\TentativeInscription;
use App\Fichier\Stockage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Durée de conservation des traces d'inscription : adresses IP, contacts masqués, justificatifs des demandes sans suite. */
final readonly class PurgeInscriptions
{
    public function __construct(
        private EntityManagerInterface $em,
        private Calendrier $calendrier,
        private Stockage $stockage,
        #[Autowire(param: 'app.inscription.journal_annees')]
        private int $annees,
        #[Autowire(param: 'app.inscription.codes_jours')]
        private int $jours,
        #[Autowire(param: 'app.inscription.justificatif_jours')]
        private int $justificatifJours,
    ) {
    }

    public function journal(): int
    {
        return $this->effacer(TentativeInscription::class, 'creeLe', "-$this->annees years");
    }

    public function codes(): int
    {
        return $this->effacer(CodeVerification::class, 'expireLe', "-$this->jours days");
    }

    /** Celui d'une demande approuvée reste : il justifie le compte ouvert. */
    public function justificatifs(): int
    {
        $maintenant = $this->calendrier->maintenant();
        /** @var list<DemandeCompte> $demandes */
        $demandes = $this->em->createQuery('SELECT d FROM '.DemandeCompte::class.' d WHERE d.statut IN (:sans_suite) AND d.traiteLe <= :limite AND d.justificatifEffaceLe IS NULL')
            ->setParameter('sans_suite', [StatutDemande::Rejetee->value, StatutDemande::Expiree->value])
            ->setParameter('limite', $maintenant->modify("-$this->justificatifJours days"))->getResult();
        foreach ($demandes as $demande) {
            $demande->effacerJustificatif($maintenant);
        }
        $this->em->flush();
        $this->stockage->effacer(...array_map(static fn (DemandeCompte $d): string => $d->getFichier(), $demandes));

        return \count($demandes);
    }

    /** @param class-string $entite */
    private function effacer(string $entite, string $date, string $duree): int
    {
        $nombre = $this->em->createQuery("DELETE FROM $entite l WHERE l.$date <= :limite")
            ->setParameter('limite', $this->calendrier->maintenant()->modify($duree))->execute();

        return is_numeric($nombre) ? (int) $nombre : 0;
    }
}
