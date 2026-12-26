<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Event\LogoutEvent;

#[AsEventListener(event: LogoutEvent::class, dispatcher: 'security.event_dispatcher.main', priority: 100)]
final readonly class DeconnexionListener
{
    public function __construct(private JournalConnexions $journal, private EntityManagerInterface $em)
    {
    }

    public function __invoke(LogoutEvent $evenement): void
    {
        $utilisateur = $evenement->getToken()?->getUser();
        if ($utilisateur instanceof Utilisateur) {
            $this->journal->deconnexion($utilisateur);
            $this->em->flush();
        }

        $evenement->setResponse(new JsonResponse(null, Response::HTTP_NO_CONTENT));
    }
}
