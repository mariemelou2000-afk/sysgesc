<?php

declare(strict_types=1);

namespace App\Etablissement\Controller;

use App\Etablissement\Liens;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Departement;
use App\Referentiel\Entity\Region;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/** Toute la géographie en une réponse (environ 420 noms) : recherche et listes liées sans autre appel (RG-30). */
final readonly class GeographieController
{
    public function __construct(private EntityManagerInterface $em, private Liens $liens)
    {
    }

    #[Route('/api/geographie', name: 'api_geographie', methods: ['GET'])]
    public function lire(): JsonResponse
    {
        $ordre = ['libelleFr' => 'ASC', 'id' => 'ASC'];
        $actifs = ['actif' => true];

        return new JsonResponse([
            'regions' => array_map($this->liens->lien(...), $this->em->getRepository(Region::class)->findBy($actifs, $ordre)),
            'departements' => array_map(fn (Departement $d): array => [...$this->liens->lien($d), 'region' => $d->region->getId()], $this->em->getRepository(Departement::class)->findBy($actifs, $ordre)),
            'arrondissements' => array_map(fn (Arrondissement $a): array => [...$this->liens->lien($a), 'departement' => $a->departement->getId()], $this->em->getRepository(Arrondissement::class)->findBy($actifs, $ordre)),
        ]);
    }
}
