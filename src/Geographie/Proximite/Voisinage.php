<?php

declare(strict_types=1);

namespace App\Geographie\Proximite;

/**
 * Ce que trouve une recherche, en codes : il s'enregistre avec un dossier, puis se lit dans les deux langues.
 *
 * @phpstan-type Voisin array{id: int, nom: string, matricule: string|null, type: string, ordre: string, secteur: string, sous_systeme: string|null, statut: string, latitude: float, longitude: float, distance: int}
 * @phpstan-type SansPosition array{approximatif: bool, arrondissement: string, nombre_arrondissement: int, departement: string, nombre_departement: int}
 */
final readonly class Voisinage
{
    /**
     * @param list<Voisin>      $voisins      les plus proches d'abord
     * @param int               $total        peut dépasser le nombre de voisins listés
     * @param SansPosition|null $sansPosition absent : aucun établissement localisé ne dit où l'on est
     */
    public function __construct(public int $rayonM, public array $voisins, public int $total, public ?array $sansPosition)
    {
    }
}
