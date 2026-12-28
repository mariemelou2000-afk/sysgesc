<?php

declare(strict_types=1);

namespace App\Recherche\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Recherche d'établissements : mots, arbre de filtres, tri. Tout le reste vient du serveur. */
final readonly class DemandeRecherche
{
    /**
     * @param array<array-key, mixed>|null $filtre    arbre, voir Requete\Criteres
     * @param list<string>|null            $colonnes  codes ; absentes : celles par défaut
     * @param list<int>|null               $selection seulement ces établissements
     */
    public function __construct(
        #[Assert\Length(max: 200, maxMessage: 'referentiel.trop_long')]
        public string $recherche = '',
        public ?array $filtre = null,
        /** Dossiers que ce compte peut valider (US-044). */
        public bool $a_valider = false,
        #[Assert\All([new Assert\Type('string')])]
        public ?array $colonnes = null,
        public string $tri = 'NOM',
        public bool $decroissant = false,
        #[Assert\Range(min: 1, max: 1_000_000)]
        public int $page = 1,
        public ?int $par_page = null,
        #[Assert\All([new Assert\Type('int')])]
        #[Assert\Count(min: 1, max: 5000)]
        public ?array $selection = null,
    ) {
    }
}
