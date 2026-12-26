<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** Ferme une session restée inactive, sans dépendre du nettoyage aléatoire de PHP. */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 20)]
final readonly class InactiviteListener
{
    private const string CLE = 'derniere_activite';

    public function __construct(
        private ClockInterface $horloge,
        #[Autowire(param: 'app.session.inactivite_maximale')]
        private int $inactiviteMaximale,
    ) {
    }

    public function __invoke(RequestEvent $evenement): void
    {
        $requete = $evenement->getRequest();
        if (!$evenement->isMainRequest() || !$requete->hasPreviousSession()) {
            return;
        }

        $session = $requete->getSession();
        $session->start();
        $maintenant = $this->horloge->now()->getTimestamp();
        $derniereActivite = $session->get(self::CLE, $maintenant);
        if (!\is_int($derniereActivite) || $maintenant - $derniereActivite > $this->inactiviteMaximale) {
            $session->invalidate();
        }
        $session->set(self::CLE, $maintenant);
    }
}
