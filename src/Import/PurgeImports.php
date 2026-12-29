<?php

declare(strict_types=1);

namespace App\Import;

use App\Audit\ActionAudit;
use App\Audit\Journal;
use App\Commun\Calendrier;
use App\Fichier\Stockage;
use App\Import\Entity\ImportLigne;
use App\Import\Entity\ImportLot;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Un import contient des données personnelles : son contenu s'efface après un délai, ses totaux restent (US-080). */
final readonly class PurgeImports
{
    public function __construct(
        private EntityManagerInterface $em,
        private Stockage $stockage,
        private Journal $journal,
        private Calendrier $calendrier,
        #[Autowire(param: 'app.import.conservation_jours')]
        private int $jours,
    ) {
    }

    /** @return int imports dont le contenu est effacé */
    public function purger(): int
    {
        $maintenant = $this->calendrier->maintenant();
        /** @var list<ImportLot> $lots */
        $lots = $this->em->createQuery('SELECT l FROM '.ImportLot::class.' l WHERE l.effaceLe IS NULL AND l.statut <> :en_cours AND COALESCE(l.termineLe, l.creeLe) <= :limite')
            ->setParameter('en_cours', StatutLot::EnCours->value)->setParameter('limite', $maintenant->modify("-$this->jours days"))->getResult();
        foreach ($lots as $lot) {
            $this->em->wrapInTransaction(function () use ($lot, $maintenant): void {
                $this->em->createQuery('DELETE FROM '.ImportLigne::class.' l WHERE l.lot = :lot')->setParameter('lot', $lot)->execute();
                $lot->effacer($maintenant);
                $this->journal->noter(ActionAudit::Import, 'import_lot', (string) $lot->getId(), ['etape' => 'effacement', 'empreinte' => $lot->getEmpreinte()]);
            });
            $this->stockage->effacer($lot->getFichier());
        }

        return \count($lots);
    }
}
