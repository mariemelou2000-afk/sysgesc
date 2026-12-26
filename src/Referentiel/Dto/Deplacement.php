<?php

declare(strict_types=1);

namespace App\Referentiel\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class Deplacement
{
    public function __construct(
        #[Assert\Choice(['haut', 'bas'], message: 'referentiel.valeur_inconnue')]
        public string $sens = '',
    ) {
    }
}
