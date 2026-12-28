<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Controller;

use App\Commun\Http\Debit;
use App\Commun\Langue\Langue;
use App\CompteEtablissement\Dto\Jeton;
use App\CompteEtablissement\Dto\SaisieCode;
use App\CompteEtablissement\Dto\SaisieCompte;
use App\CompteEtablissement\Dto\SaisieIdentification;
use App\CompteEtablissement\Inscription;
use App\Utilisateur\Repository\DemandeReinitialisationRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/** Page publique « Créer le compte de mon établissement » (US-066). */
#[Route('/api/inscription', name: 'api_inscription')]
final readonly class InscriptionController
{
    public function __construct(private Inscription $inscription, private RateLimiterFactoryInterface $inscriptionIpLimiter)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function etat(): JsonResponse
    {
        return new JsonResponse($this->inscription->etat(), headers: ['Cache-Control' => 'no-store']);
    }

    #[Route('/identification', name: '_identification', methods: ['POST'])]
    public function identification(Request $requete, #[MapRequestPayload] SaisieIdentification $saisie): JsonResponse
    {
        Debit::limiter($this->inscriptionIpLimiter, $requete);
        $this->inscription->identifier($saisie, self::langue($requete));

        return $this->etat();
    }

    #[Route('/code/envoi', name: '_renvoi', methods: ['POST'])]
    public function renvoi(Request $requete): JsonResponse
    {
        Debit::limiter($this->inscriptionIpLimiter, $requete);
        $this->inscription->renvoyerCode(self::langue($requete));

        return $this->etat();
    }

    #[Route('/code', name: '_code', methods: ['POST'])]
    public function code(Request $requete, #[MapRequestPayload] SaisieCode $saisie): JsonResponse
    {
        Debit::limiter($this->inscriptionIpLimiter, $requete);
        $this->inscription->verifierCode($saisie->code);

        return $this->etat();
    }

    #[Route('/compte', name: '_compte', methods: ['POST'])]
    public function compte(Request $requete, #[MapRequestPayload] SaisieCompte $saisie): JsonResponse
    {
        Debit::limiter($this->inscriptionIpLimiter, $requete);
        $this->inscription->creerCompte($saisie);

        return new JsonResponse(['etape' => 'confirmation'], Response::HTTP_ACCEPTED);
    }

    #[Route('/confirmation', name: '_confirmation', methods: ['POST'])]
    public function confirmation(Request $requete, #[MapRequestPayload] Jeton $jeton, ResetPasswordHelperInterface $liens, DemandeReinitialisationRepository $demandes): JsonResponse
    {
        Debit::limiter($this->inscriptionIpLimiter, $requete);
        $this->inscription->confirmer($jeton->jeton, $liens, $demandes);

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    private static function langue(Request $requete): Langue
    {
        return Langue::tryFrom($requete->getLocale()) ?? Langue::PAR_DEFAUT;
    }
}
