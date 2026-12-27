<?php

declare(strict_types=1);

namespace App\Utilisateur\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class MotifSuspension
{
    public function __construct(
        #[Assert\NotBlank(message: 'utilisateur.motif_requis', normalizer: 'trim')]
        #[Assert\Length(max: 500, maxMessage: 'referentiel.trop_long')]
        public string $motif = '',
    ) {
    }
}
