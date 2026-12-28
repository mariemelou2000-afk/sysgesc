<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use App\Commun\Erreur\ErreurMetier;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/** Connexion par adresse et mot de passe ; en cas de succès, SessionController répond. */
final class ConnexionAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private readonly VerificateurIdentifiants $verificateur,
        private readonly RateLimiterFactoryInterface $connexionIpLimiter,
    ) {
    }

    public function supports(Request $request): bool
    {
        return 'api_connexion' === $request->attributes->get('_route');
    }

    public function authenticate(Request $request): SelfValidatingPassport
    {
        // Seuls les échecs sont comptés : plusieurs agents peuvent partager une adresse IP.
        $limite = $this->connexionIpLimiter->create($request->getClientIp());
        $etat = $limite->consume(0);
        if ($etat->getRemainingTokens() < 1) {
            throw new TooManyRequestsHttpException(max(1, $etat->getRetryAfter()->getTimestamp() - time()));
        }

        try {
            $donnees = $request->toArray();
        } catch (\Symfony\Component\HttpFoundation\Exception\JsonException $erreur) {
            throw new BadRequestHttpException(previous: $erreur);
        }
        $email = $donnees['email'] ?? null;
        $motDePasse = $donnees['mot_de_passe'] ?? null;
        if (!\is_string($email) || !\is_string($motDePasse) || \strlen($email) > 180 || \strlen($motDePasse) > 4096) {
            throw new BadRequestHttpException();
        }

        $utilisateur = $this->verificateur->verifier($email, $motDePasse);
        if ($utilisateur instanceof MotifRefus) {
            $limite->consume();
            throw new CustomUserMessageAuthenticationException($utilisateur->cle());
        }

        return new SelfValidatingPassport(new UserBadge($utilisateur->getUserIdentifier(), static fn () => $utilisateur));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): never
    {
        // Même réponse tant que le mot de passe n'est pas le bon : ne pas révéler qu'un compte existe ou est verrouillé.
        throw new ErreurMetier($exception instanceof CustomUserMessageAuthenticationException ? $exception->getMessageKey() : 'connexion.refusee', statut: 401);
    }
}
