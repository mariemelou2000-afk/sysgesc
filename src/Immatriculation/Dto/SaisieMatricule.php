<?php

declare(strict_types=1);

namespace App\Immatriculation\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Matricule repris par import, tel qu'il figure sur le document. */
final readonly class SaisieMatricule
{
    public function __construct(
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 20, maxMessage: 'referentiel.trop_long', normalizer: 'trim')]
        public string $matricule = '',
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 1000, maxMessage: 'referentiel.trop_long')]
        public string $motif = '',
    ) {
    }
}
