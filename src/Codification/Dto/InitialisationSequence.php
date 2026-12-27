<?php

declare(strict_types=1);

namespace App\Codification\Dto;

use App\Codification\Entity\SequenceMatricule;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class InitialisationSequence
{
    public function __construct(
        /** Dernier numéro d'ordre déjà attribué ; 0 s'il n'y en a aucun. */
        #[Assert\NotNull(message: 'referentiel.requis')]
        #[Assert\Range(min: 0, max: SequenceMatricule::MAXIMUM, notInRangeMessage: 'sequence.hors_limites')]
        public ?int $valeur = null,
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 1000, maxMessage: 'referentiel.trop_long')]
        public string $motif = '',
        #[Assert\IsTrue(message: 'sequence.confirmation_requise')]
        public bool $confirmation = false,
    ) {
    }
}
