<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use App\Commun\Saisie\Controle;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class MotifRejet
{
    public function __construct(
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: [Controle::class, 'texte'])]
        #[Assert\Length(max: 500, maxMessage: 'referentiel.trop_long')]
        public string $motif = '',
    ) {
    }
}
