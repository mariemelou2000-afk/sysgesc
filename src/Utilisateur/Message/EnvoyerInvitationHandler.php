<?php

declare(strict_types=1);

namespace App\Utilisateur\Message;

use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Securite\Invitation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Traité avec les autres courriels ; un échec est repris (App\Notification\Reprises). */
#[AsMessageHandler]
final readonly class EnvoyerInvitationHandler
{
    public function __construct(private EntityManagerInterface $em, private Invitation $invitation)
    {
    }

    public function __invoke(EnvoyerInvitation $message): void
    {
        $compte = $this->em->find(Utilisateur::class, $message->compte);
        if (null !== $compte && ($compte->peutSeConnecter() || $compte->attendActivation()) && Invitation::empreinte($compte) === $message->empreinte) {
            $this->invitation->transmettre($compte);
        }
    }
}
