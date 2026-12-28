<?php

declare(strict_types=1);

namespace App\Attestation\Controller;

use App\Attestation\Verification;
use App\Commun\Http\Debit;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/** Page publique ouverte par le QR code (US-046, RG-82). */
final readonly class VerificationController
{
    public function __construct(private RateLimiterFactoryInterface $verificationIpLimiter, private RateLimiterFactoryInterface $verificationInconnueIpLimiter, private Verification $verification)
    {
    }

    /** Un jeton inconnu et un jeton mal formé donnent la même réponse. */
    #[Route('/api/verifier/{jeton}', name: 'api_verifier', methods: ['GET'])]
    public function __invoke(string $jeton, Request $requete): JsonResponse
    {
        Debit::limiter($this->verificationIpLimiter, $requete);

        $verification = $this->verification->pour($jeton);
        if (null === $verification) {
            Debit::limiter($this->verificationInconnueIpLimiter, $requete);
            throw new NotFoundHttpException();
        }

        return new JsonResponse($verification, headers: [
            'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex',
        ]);
    }
}
