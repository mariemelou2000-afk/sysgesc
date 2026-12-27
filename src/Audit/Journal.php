<?php

declare(strict_types=1);

namespace App\Audit;

use App\Audit\Entity\JournalAudit;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Note une action qui n'écrit rien en base, donc invisible de l'écouteur : export, téléchargement… */
final readonly class Journal
{
    public function __construct(
        private EntityManagerInterface $em,
        private ContexteAudit $contexte,
        private ClockInterface $horloge,
    ) {
    }

    /** @param array<string, mixed> $details */
    public function noter(ActionAudit $action, string $entite, string $entiteId, array $details): void
    {
        $this->em->persist(new JournalAudit(
            $action, $entite, $entiteId, null, $details, $this->contexte->utilisateurId(), $this->contexte->ip(),
            $this->horloge->now()->setTimezone(new \DateTimeZone('UTC')),
        ));
        $this->em->flush();
    }
}
