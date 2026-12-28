<?php

declare(strict_types=1);

namespace App\Recherche\Dto;

use App\Recherche\PorteeFiltre;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SaisieFiltre
{
    /** @param array<array-key, mixed>|null $filtre arbre, voir Requete\Criteres */
    public function __construct(
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 100, maxMessage: 'referentiel.trop_long')]
        public string $nom = '',
        #[Assert\Length(max: 200, maxMessage: 'referentiel.trop_long')]
        public string $recherche = '',
        public ?array $filtre = null,
        public PorteeFiltre $portee = PorteeFiltre::Prive,
    ) {
    }
}
