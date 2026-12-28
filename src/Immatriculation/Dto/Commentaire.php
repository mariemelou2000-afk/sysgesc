<?php

declare(strict_types=1);

namespace App\Immatriculation\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Texte facultatif qui accompagne une transition. */
final readonly class Commentaire
{
    public function __construct(
        #[Assert\Length(max: 1000, maxMessage: 'referentiel.trop_long')]
        public ?string $commentaire = null,
    ) {
    }
}
