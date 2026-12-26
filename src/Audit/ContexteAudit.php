<?php

declare(strict_types=1);

namespace App\Audit;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/** Qui agit, et depuis quelle adresse. Vide pour une commande ou une tâche planifiée. */
final readonly class ContexteAudit
{
    public function __construct(
        private TokenStorageInterface $jetons,
        private RequestStack $requetes,
    ) {
    }

    public function utilisateurId(): ?int
    {
        $utilisateur = $this->jetons->getToken()?->getUser();

        return $utilisateur instanceof ActeurAudit ? $utilisateur->getId() : null;
    }

    public function ip(): ?string
    {
        return $this->requetes->getMainRequest()?->getClientIp();
    }
}
