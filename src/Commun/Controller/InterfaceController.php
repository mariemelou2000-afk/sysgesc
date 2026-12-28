<?php

declare(strict_types=1);

namespace App\Commun\Controller;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Sert l'interface React construite dans public/ pour toute adresse qui n'est ni l'API
 * ni un fichier : le routage des écrans est fait par le navigateur.
 */
final readonly class InterfaceController
{
    public function __construct(
        #[Autowire(param: 'app.interface.index')]
        private string $index,
    ) {
    }

    // Une adresse contenant un point désigne un fichier : absent, il doit donner une erreur 404.
    #[Route(
        '/{chemin}',
        name: 'interface',
        requirements: ['chemin' => '(?!api(?:/|$))[^.]*'],
        defaults: ['chemin' => ''],
        methods: ['GET'],
        priority: -100,
    )]
    public function __invoke(string $chemin): Response
    {
        $contenu = is_file($this->index) ? file_get_contents($this->index) : false;
        if (false === $contenu) {
            throw new ServiceUnavailableHttpException(message: 'Interface absente : exécuter « npm run build ».');
        }

        // Le nom des fichiers JS/CSS change à chaque build : cette page doit être revalidée.
        return new Response($contenu, headers: [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache',
            // L'adresse d'une vérification ne doit être connue que par le QR code : ni moteur de recherche, ni site tiers.
            ...(str_starts_with($chemin, 'verifier/') ? ['X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer'] : []),
        ]);
    }
}
