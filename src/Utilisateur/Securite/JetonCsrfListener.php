<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use App\Commun\Erreur\ErreurMetier;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Toute écriture de l'API, connexion et déconnexion comprises, exige le jeton de la session,
 * fourni par GET /api/session. Passe avant l'authentification (priorité 8).
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 9)]
final readonly class JetonCsrfListener
{
    public const string IDENTIFIANT = 'api';
    public const string ENTETE = 'X-CSRF-Token';

    public function __construct(private CsrfTokenManagerInterface $jetons)
    {
    }

    public function __invoke(RequestEvent $evenement): void
    {
        $requete = $evenement->getRequest();
        if (!$evenement->isMainRequest()
            || $requete->isMethodSafe()
            || !str_starts_with($requete->getPathInfo(), '/api/')
        ) {
            return;
        }

        $jeton = $requete->headers->get(self::ENTETE);
        if (null === $jeton || !$this->jetons->isTokenValid(new CsrfToken(self::IDENTIFIANT, $jeton))) {
            throw new ErreurMetier('erreur.csrf', statut: 403);
        }
    }
}
