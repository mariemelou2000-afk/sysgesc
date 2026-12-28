<?php

declare(strict_types=1);

namespace App\Etablissement\Controller;

use App\Acces\Permission;
use App\Etablissement\Dto\MotifRejet;
use App\Etablissement\Dto\SaisiePosition;
use App\Etablissement\LectureEtablissements;
use App\Etablissement\Positions;
use App\Immatriculation\VerificationsProximite;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class PositionsController
{
    public function __construct(private LectureEtablissements $lecture, private Positions $positions, private VerificationsProximite $verifications)
    {
    }

    #[Route('/api/etablissements/{id}/position', name: 'api_etablissements_position', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function proposer(int $id, #[MapRequestPayload] SaisiePosition $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, Permission::GpsProposer);
        $this->positions->proposer($etablissement, $saisie, $compte);
        $this->verifications->lancerPourDossier($etablissement, $compte);

        return new JsonResponse($this->lecture->presenter($etablissement, $compte));
    }

    #[Route('/api/etablissements/{id}/positions/{position}/validation', name: 'api_etablissements_position_valider', requirements: ['id' => '\d+', 'position' => '\d+'], methods: ['POST'])]
    public function valider(int $id, int $position, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return $this->traiter($id, $position, null, $compte);
    }

    #[Route('/api/etablissements/{id}/positions/{position}/rejet', name: 'api_etablissements_position_rejeter', requirements: ['id' => '\d+', 'position' => '\d+'], methods: ['POST'])]
    public function rejeter(int $id, int $position, #[MapRequestPayload] MotifRejet $saisie, #[CurrentUser] Utilisateur $compte): JsonResponse
    {
        return $this->traiter($id, $position, $saisie->motif, $compte);
    }

    /**
     * @param array{tuiles: string, source: string, source_adresse: string} $satellite
     *
     * Fond de carte et emprise, réglables sans refaire l'interface
     */
    #[Route('/api/carte', name: 'api_carte', methods: ['GET'])]
    public function carte(
        #[Autowire(param: 'app.carte.tuiles')] string $tuiles,
        #[Autowire(param: 'app.carte.source')] string $source,
        #[Autowire(param: 'app.carte.source_adresse')] string $adresse,
        #[Autowire(param: 'app.carte.satellite')] array $satellite,
        #[Autowire(param: 'app.gps.emprise')] mixed $emprise,
    ): JsonResponse {
        return new JsonResponse(['tuiles' => $tuiles, 'source' => $source, 'source_adresse' => $adresse, 'satellite' => '' === $satellite['tuiles'] ? null : $satellite, 'emprise' => $emprise]);
    }

    private function traiter(int $id, int $position, ?string $motif, Utilisateur $compte): JsonResponse
    {
        $etablissement = $this->lecture->trouver($id, $compte, Permission::GpsValider);
        $this->positions->traiter($etablissement, $position, $motif, $compte);

        return new JsonResponse($this->lecture->presenter($etablissement, $compte));
    }
}
