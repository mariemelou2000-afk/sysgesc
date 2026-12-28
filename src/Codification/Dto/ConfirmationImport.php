<?php

declare(strict_types=1);

namespace App\Codification\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ConfirmationImport
{
    public function __construct(
        /** Valeur affichée : refusée si le calcul en donne maintenant une autre. */
        #[Assert\NotNull(message: 'referentiel.requis')]
        public ?int $valeur = null,
        #[Assert\IsTrue(message: 'sequence.confirmation_requise')]
        public bool $confirmation = false,
        /** Exigé quand des numéros sont très au-dessus des autres. */
        public bool $numerosVerifies = false,
    ) {
    }
}
