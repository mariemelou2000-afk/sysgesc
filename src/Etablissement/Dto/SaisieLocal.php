<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Sans nombre : non renseigné. */
final readonly class SaisieLocal
{
    public function __construct(
        public int $typeLocal,
        #[Assert\Range(notInRangeMessage: 'nombre.limites', min: 0, max: 9999)]
        public ?int $nombre = null,
        public ?int $specialite = null,
    ) {
    }
}
