<?php

declare(strict_types=1);

namespace App\Extension\Controller;

use App\Acces\Permission;
use App\Etablissement\LectureEtablissements;
use App\Etablissement\Rubriques;
use App\Extension\Applications;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Appliquer une extension (US-070) : droit distinct de la saisie (docs/03 §3). */
final readonly class ApplicationController
{
    public function __construct(private LectureEtablissements $lecture, private Rubriques $rubriques, private Applications $applications)
    {
    }

    #[Route('/api/etablissements/{id}/actes/{acte}/application', name: 'api_extension_appliquer', requirements: ['id' => '\d+', 'acte' => '\d+'], methods: ['POST'])]
    public function __invoke(int $id, int $acte, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, Permission::ActeAppliquer);
        $this->rubriques->enregistrer('actes', $etablissement, $compte, Permission::ActeAppliquer, fn () => $this->applications->appliquer($etablissement, $acte, $compte));

        return new JsonResponse($this->lecture->presenter($etablissement, $compte));
    }
}
