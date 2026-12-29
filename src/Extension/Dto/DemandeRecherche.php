<?php

declare(strict_types=1);

namespace App\Extension\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Un matricule, ou un nom avec son arrondissement. */
final readonly class DemandeRecherche
{
    public function __construct(
        /** Envoyé, même vide : la recherche se fait par matricule. */
        #[Assert\Length(max: 50, maxMessage: 'referentiel.trop_long')]
        public ?string $matricule = null,
        #[Assert\Length(max: 255, maxMessage: 'referentiel.trop_long')]
        public ?string $nom = null,
        public ?int $arrondissement = null,
    ) {
    }
}
