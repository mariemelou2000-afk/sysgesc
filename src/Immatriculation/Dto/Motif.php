<?php

declare(strict_types=1);

namespace App\Immatriculation\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Texte obligatoire du validateur qui renvoie ou rejette un dossier. */
final readonly class Motif
{
    public function __construct(
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 1000, maxMessage: 'referentiel.trop_long')]
        public string $motif = '',
    ) {
    }
}
