<?php

declare(strict_types=1);

namespace App\Commun\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** Limite les appels d'une même adresse IP (docs/10), ou d'un même compte. */
final class Debit
{
    public static function limiter(RateLimiterFactoryInterface $limiteur, Request $requete): void
    {
        self::compter($limiteur, (string) $requete->getClientIp());
    }

    public static function compter(RateLimiterFactoryInterface $limiteur, string $cle): void
    {
        $etat = $limiteur->create($cle)->consume();
        if (!$etat->isAccepted()) {
            throw new TooManyRequestsHttpException(max(1, $etat->getRetryAfter()->getTimestamp() - time()));
        }
    }
}
