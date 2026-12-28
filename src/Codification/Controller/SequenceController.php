<?php

declare(strict_types=1);

namespace App\Codification\Controller;

use App\Codification\Dto\ConfirmationImport;
use App\Codification\Dto\InitialisationSequence;
use App\Codification\Sequence;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Accès : garde /api/admin (config/packages/security.yaml). */
#[Route('/api/admin/sequence', name: 'api_admin_sequence')]
final readonly class SequenceController
{
    public function __construct(private Sequence $sequence)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function lire(): JsonResponse
    {
        return new JsonResponse($this->sequence->decrire());
    }

    #[Route('/etat', name: '_etat', methods: ['GET'])]
    public function etat(): JsonResponse
    {
        return new JsonResponse(['initialisee' => $this->sequence->estInitialisee()]);
    }

    #[Route('', name: '_initialiser', methods: ['PUT'])]
    public function initialiser(#[MapRequestPayload] InitialisationSequence $saisie): JsonResponse
    {
        $this->sequence->initialiser($saisie);

        return new JsonResponse($this->sequence->decrire());
    }

    #[Route('/import', name: '_import', methods: ['PUT'])]
    public function initialiserDepuisImport(#[MapRequestPayload] ConfirmationImport $saisie): JsonResponse
    {
        $this->sequence->initialiserDepuisImport($saisie);

        return new JsonResponse($this->sequence->decrire());
    }
}
