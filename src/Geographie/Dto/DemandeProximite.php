<?php

declare(strict_types=1);

namespace App\Geographie\Dto;

use App\Geographie\Proximite\TypeCentre;
use App\Referentiel\Secteur;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Recherche autour d'un centre. Les filtres portent seulement sur les champs visibles hors du périmètre : un autre
 * filtre (contacts, équipements…) révélerait par ses réponses ce que l'exception ne montre pas (RG-106).
 */
#[Assert\Expression('this.centre.value === "ETABLISSEMENT" ? this.etablissement !== null : (this.latitude !== null && this.longitude !== null)', message: 'proximite.centre_incomplet')]
final readonly class DemandeProximite
{
    /**
     * @param int|null      $rayon_m       en mètres ; absent : rayon par défaut
     * @param list<Secteur> $secteurs
     * @param list<string>  $ordres
     * @param list<string>  $types
     * @param list<string>  $sous_systemes
     * @param list<string>  $statuts
     * @param bool          $inactifs      statuts écartés d'ordinaire compris, comme fermé ou clandestin (RG-109) ; sans effet si des statuts sont choisis
     * @param string|null   $jeton         reçu avec les résultats affichés : les exporter n'est pas une nouvelle recherche
     */
    public function __construct(
        public TypeCentre $centre,
        public ?int $etablissement = null,
        #[Assert\Range(min: -90, max: 90)]
        public ?float $latitude = null,
        #[Assert\Range(min: -180, max: 180)]
        public ?float $longitude = null,
        public ?int $rayon_m = null,
        #[Assert\Count(max: 10)]
        public array $secteurs = [],
        #[Assert\Count(max: 50)]
        #[Assert\All([new Assert\Type('string')])]
        public array $ordres = [],
        #[Assert\Count(max: 50)]
        #[Assert\All([new Assert\Type('string')])]
        public array $types = [],
        #[Assert\Count(max: 50)]
        #[Assert\All([new Assert\Type('string')])]
        public array $sous_systemes = [],
        #[Assert\Count(max: 50)]
        #[Assert\All([new Assert\Type('string')])]
        public array $statuts = [],
        public bool $inactifs = false,
        public ?string $jeton = null,
    ) {
    }
}
