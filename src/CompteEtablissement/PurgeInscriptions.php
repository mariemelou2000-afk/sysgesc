<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\Commun\Calendrier;
use App\CompteEtablissement\Entity\CodeVerification;
use App\CompteEtablissement\Entity\TentativeInscription;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Durée de conservation des traces d'inscription : des adresses IP et des contacts masqués. */
final readonly class PurgeInscriptions
{
    public function __construct(
        private EntityManagerInterface $em,
        private Calendrier $calendrier,
        #[Autowire(param: 'app.inscription.journal_annees')]
        private int $annees,
        #[Autowire(param: 'app.inscription.codes_jours')]
        private int $jours,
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

    /** @param class-string $entite */
    private function effacer(string $entite, string $date, string $duree): int
    {
        $nombre = $this->em->createQuery("DELETE FROM $entite l WHERE l.$date <= :limite")
            ->setParameter('limite', $this->calendrier->maintenant()->modify($duree))->execute();

        return is_numeric($nombre) ? (int) $nombre : 0;
    }
}
