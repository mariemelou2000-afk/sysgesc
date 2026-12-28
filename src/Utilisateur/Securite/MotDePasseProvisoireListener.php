<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use App\Commun\Erreur\ErreurMetier;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/** Mot de passe provisoire : rien d'autre que le changer (US-026). Après le pare-feu (priorité 8), qui traite la connexion et la déconnexion. */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 7)]
final readonly class MotDePasseProvisoireListener
{
    /** Ce qui sert à changer le mot de passe, et les adresses publiques : y lire le compte rouvrirait sa session. Le reste est fermé. */
    private const array ROUTES = [
        'api_session', 'api_connexion', 'api_session_langue', 'api_session_mot_de_passe',
        'interface', 'api_sante', 'api_verifier', 'api_mot_de_passe_demande', 'api_mot_de_passe_reinitialisation',
    ];

    public function __construct(private TokenStorageInterface $jetons)
    {
    }

    public function __invoke(RequestEvent $evenement): void
    {
        if (!$evenement->isMainRequest() || \in_array($evenement->getRequest()->attributes->get('_route'), self::ROUTES, true)) {
            return;
        }
        $compte = $this->jetons->getToken()?->getUser();
        if ($compte instanceof Utilisateur && $compte->doitChangerMotDePasse()) {
            throw new ErreurMetier('mot_de_passe.a_changer', statut: 403);
        }
    }
}
