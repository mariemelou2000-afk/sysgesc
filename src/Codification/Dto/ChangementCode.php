<?php

declare(strict_types=1);

namespace App\Codification\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ChangementCode
{
    public function __construct(
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        public string $codeMatricule = '',
        #[Assert\Length(max: 500, maxMessage: 'referentiel.trop_long')]
        public ?string $commentaire = null,
    ) {
    }
}
