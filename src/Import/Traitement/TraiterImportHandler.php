<?php

declare(strict_types=1);

namespace App\Import\Traitement;

use App\Commun\Memoire;
use App\Import\Message;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Traite des paquets pendant un temps limité, puis laisse la suite à un autre message : la tâche planifiée s'arrête
 * ainsi à l'heure, et les courriels passent entre deux. Un message perdu ou en double est sans effet sur les données.
 */
#[AsMessageHandler]
final readonly class TraiterImportHandler
{
    private const string MEMOIRE = '256M';

    public function __construct(
        private Traitement $traitement,
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
        #[Autowire(param: 'app.import.secondes_par_message')]
        private int $secondes,
    ) {
    }

    public function __invoke(TraiterImport $message): void
    {
        Memoire::garantir(self::MEMOIRE);
        $fin = microtime(true) + $this->secondes;
        try {
            do {
                $reste = $this->traitement->avancer($message->lotId);
            } while ($reste && microtime(true) < $fin);
        } catch (\Throwable $erreur) {
            $this->logger->error('Import interrompu.', ['lot' => $message->lotId, 'exception' => $erreur]);
            $this->traitement->interrompre($message->lotId, new Message('fichier.interrompu'));

            return;
        }
        if ($reste) {
            $this->bus->dispatch(new TraiterImport($message->lotId));
        }
    }
}
