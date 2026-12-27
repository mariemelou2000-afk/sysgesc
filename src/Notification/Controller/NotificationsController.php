<?php

declare(strict_types=1);

namespace App\Notification\Controller;

use App\Notification\Canal;
use App\Notification\CentreNotifications;
use App\Notification\Preferences;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Chacun ne lit et ne règle que ses propres notifications. */
#[Route('/api/notifications', name: 'api_notifications')]
final readonly class NotificationsController
{
    public function __construct(private CentreNotifications $centre, private Preferences $preferences)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function lister(#[CurrentUser] Utilisateur $compte, #[MapQueryParameter] int $page = 1): JsonResponse
    {
        return new JsonResponse($this->centre->page($compte, $page));
    }

    #[Route('/nombre', name: '_nombre', methods: ['GET'])]
    public function nombre(#[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse(['non_lues' => $this->centre->nonLues($compte)]);
    }

    #[Route('/{id}/lecture', name: '_lire', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function lire(int $id, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $this->centre->lire($compte, $id);

        return $this->nombre($compte);
    }

    #[Route('/lecture', name: '_tout_lire', methods: ['POST'])]
    public function toutLire(#[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $this->centre->toutLire($compte);

        return $this->nombre($compte);
    }

    #[Route('/preferences', name: '_preferences', methods: ['GET'])]
    public function preferences(#[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return new JsonResponse($this->preferences->presenter($compte));
    }

    #[Route('/preferences/{type}/{canal}', name: '_regler', methods: ['PUT'])]
    public function regler(string $type, Canal $canal, Request $requete, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $actif = $requete->getPayload()->all()['actif'] ?? null;
        if (!\is_bool($actif)) {
            throw new BadRequestHttpException();
        }
        $this->preferences->regler($compte, $type, $canal, $actif);

        return $this->preferences($compte);
    }
}
