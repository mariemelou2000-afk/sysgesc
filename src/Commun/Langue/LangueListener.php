<?php

declare(strict_types=1);

namespace App\Commun\Langue;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Langue de la requête : choix de l'utilisateur (cookie), sinon navigateur, sinon français (RG-93).
 *
 * Passe avant le routeur (priorité 32) pour que les erreurs 404 et 405 soient aussi traduites.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 40)]
final readonly class LangueListener
{
    public const string COOKIE = 'langue';

    public function __invoke(RequestEvent $evenement): void
    {
        if (!$evenement->isMainRequest()) {
            return;
        }

        $requete = $evenement->getRequest();
        $langue = self::determiner($requete)->value;
        $requete->setLocale($langue);
        $requete->attributes->set('_locale', $langue);
    }

    private static function determiner(Request $requete): Langue
    {
        // all() et non get() : un cookie « langue[] » ne doit pas provoquer d'erreur.
        $choix = $requete->cookies->all()[self::COOKIE] ?? null;
        if (\is_string($choix) && null !== $langue = Langue::tryFrom($choix)) {
            return $langue;
        }

        if ([] === $requete->getLanguages()) {
            return Langue::PAR_DEFAUT;
        }

        return Langue::tryFrom((string) $requete->getPreferredLanguage(Langue::codes())) ?? Langue::PAR_DEFAUT;
    }
}
