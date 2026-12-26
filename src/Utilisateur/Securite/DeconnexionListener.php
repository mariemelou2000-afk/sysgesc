<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Event\LogoutEvent;

#[AsEventListener(event: LogoutEvent::class, dispatcher: 'security.event_dispatcher.main', priority: 100)]
final class DeconnexionListener
{
    public function __invoke(LogoutEvent $evenement): void
    {
        $evenement->setResponse(new JsonResponse(null, Response::HTTP_NO_CONTENT));
    }
}
