<?php

declare(strict_types=1);

namespace App\Commun\Controller;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Point de contrôle public : état de l'application et de la base, sans détail technique.
 */
final readonly class SanteController
{
    public function __construct(
        private Connection $connexion,
        private LoggerInterface $logger,
    ) {
    }

    #[Route('/api/health', name: 'api_sante', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $baseDisponible = $this->baseDisponible();

        $reponse = new JsonResponse(
            [
                'statut' => $baseDisponible ? 'ok' : 'erreur',
                'base_de_donnees' => $baseDisponible ? 'ok' : 'indisponible',
            ],
            $baseDisponible ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE,
        );
        $reponse->headers->set('Cache-Control', 'no-store');

        return $reponse;
    }

    private function baseDisponible(): bool
    {
        try {
            $this->connexion->executeQuery('SELECT 1')->free();

            return true;
        } catch (\Throwable $erreur) {
            $this->logger->error('Base de données indisponible.', ['exception' => $erreur]);

            return false;
        }
    }
}
