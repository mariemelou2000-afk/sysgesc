<?php

declare(strict_types=1);

namespace App\Audit;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/** Qui agit, et depuis quelle adresse. Vide pour une commande ou une tâche planifiée. */
final class ContexteAudit
{
    /** Au nom de qui une tâche planifiée agit. */
    private ?int $mandant = null;
    /** @var \WeakMap<object, string> */
    private \WeakMap $origines;

    public function __construct(
        private readonly TokenStorageInterface $jetons,
        private readonly RequestStack $requetes,
    ) {
        $this->origines = new \WeakMap();
    }

    /** Pour une tâche planifiée : null à la fin. */
    public function agirPour(?int $utilisateurId): void
    {
        $this->mandant = $utilisateurId;
    }

    /** Ce qui explique l'écriture à venir de cette entité, par exemple « import:3:120 » (lot, ligne). */
    public function rattacher(object $entite, string $origine): void
    {
        $this->origines[$entite] = $origine;
    }

    public function origine(object $entite): ?string
    {
        return $this->origines[$entite] ?? null;
    }

    public function utilisateurId(): ?int
    {
        $utilisateur = $this->jetons->getToken()?->getUser();

        return $utilisateur instanceof ActeurAudit ? $utilisateur->getId() : $this->mandant;
    }

    public function ip(): ?string
    {
        return $this->requetes->getMainRequest()?->getClientIp();
    }
}
