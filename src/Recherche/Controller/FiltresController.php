<?php

declare(strict_types=1);

namespace App\Recherche\Controller;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Recherche\CatalogueFiltres;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class FiltresController
{
    public function __construct(private CatalogueFiltres $catalogue, private Droits $droits)
    {
    }

    /** Réservé à qui peut chercher : le compte établissement n'a que sa propre fiche. */
    #[Route('/api/filtres/catalogue', name: 'api_filtres_catalogue', methods: ['GET'])]
    public function catalogue(#[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $this->droits->exiger($compte, Permission::EtablissementVoir);

        return new JsonResponse($this->catalogue->decrire($compte));
    }
}
