<?php

declare(strict_types=1);

namespace App\Commun\Controller;

use App\Exploitation\PassageTaches;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Point de contrôle public : état de l'application, de la base et des tâches planifiées, sans détail technique.
 */
final readonly class SanteController
{
    public function __construct(
        private Connection $connexion,
        private LoggerInterface $logger,
        private PassageTaches $taches,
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
                // Le site marche encore : le code de la réponse ne change pas.
                'taches' => $this->taches->enRetard() ? 'en_retard' : 'ok',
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
