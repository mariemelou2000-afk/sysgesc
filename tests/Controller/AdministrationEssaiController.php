<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Adresse d'administration de test : les vraies arrivent au jalon 1. */
final class AdministrationEssaiController
{
    #[Route('/api/admin/essai', methods: ['GET', 'POST'])]
    public function __invoke(): Response
    {
        return new Response(status: 204);
    }
}
