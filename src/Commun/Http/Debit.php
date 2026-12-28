<?php

declare(strict_types=1);

namespace App\Commun\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** Limite les appels d'une même adresse IP (docs/10). */
final class Debit
{
    public static function limiter(RateLimiterFactoryInterface $limiteur, Request $requete): void
    {
        $etat = $limiteur->create($requete->getClientIp())->consume();
        if (!$etat->isAccepted()) {
            throw new TooManyRequestsHttpException(max(1, $etat->getRetryAfter()->getTimestamp() - time()));
        }
    }
}
