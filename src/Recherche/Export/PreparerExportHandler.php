<?php

declare(strict_types=1);

namespace App\Recherche\Export;

use App\Audit\ContexteAudit;
use App\Notification\Evenement;
use App\Notification\Notifier;
use App\Recherche\Entity\ExportDemande;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** L'auteur est prévenu dans tous les cas ; un message en double est sans effet. */
#[AsMessageHandler]
final readonly class PreparerExportHandler
{
    public function __construct(
        private EntityManagerInterface $em,
        private ManagerRegistry $doctrine,
        private Exports $exports,
        private ContexteAudit $audit,
        private Notifier $notifier,
        private LoggerInterface $logger,
        #[Autowire(param: 'app.export.validite_heures')]
        private int $heures,
    ) {
    }

    public function __invoke(PreparerExport $message): void
    {
        $this->em->clear();
        $export = $this->em->find(ExportDemande::class, $message->exportId);
        if (null === $export || StatutExport::EnCours !== $export->getStatut()) {
            return;
        }
        $this->audit->agirPour($export->getUtilisateur()->getId());
        try {
            $this->exports->preparer($export);
        } catch (\Throwable $erreur) {
            $this->logger->error('Export interrompu.', ['export' => $message->exportId, 'exception' => $erreur]);
            $this->doctrine->resetManager();
            $export = $this->em->find(ExportDemande::class, $message->exportId) ?? throw $erreur;
            $export->echouer();
            $this->em->flush();
        } finally {
            $this->audit->agirPour(null);
        }
        $pret = StatutExport::Pret === $export->getStatut();
        $this->notifier->notifierComptes(new Evenement($pret ? 'EXPORT_PRET' : 'EXPORT_ECHEC', ['nombre' => (int) $export->getNombreLignes(), 'heures' => $this->heures], '/exports'), $export->getUtilisateur());
    }
}
