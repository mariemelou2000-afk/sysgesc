<?php

declare(strict_types=1);

namespace App\Commun;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Exécute un travail court une fois la réponse envoyée. La durée de la réponse ne révèle alors
 * pas si le travail a eu lieu, et un échec n'atteint pas l'utilisateur.
 */
#[AsEventListener(event: KernelEvents::TERMINATE, method: 'executer')]
final class TachesApresReponse implements ResetInterface
{
    /** @var list<\Closure(): void> */
    private array $taches = [];

    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    /** @param \Closure(): void $tache */
    public function ajouter(\Closure $tache): void
    {
        $this->taches[] = $tache;
    }

    public function executer(): void
    {
        $taches = $this->taches;
        $this->taches = [];
        foreach ($taches as $tache) {
            try {
                $tache();
            } catch (\Throwable $erreur) {
                $this->logger->error("Échec d'une tâche exécutée après la réponse.", ['exception' => $erreur]);
            }
        }
    }

    public function reset(): void
    {
        $this->taches = [];
    }
}
