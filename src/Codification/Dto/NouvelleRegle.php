<?php

declare(strict_types=1);

namespace App\Codification\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class NouvelleRegle
{
    /** @param list<int> $natures */
    public function __construct(
        #[Assert\Positive(message: 'referentiel.requis')]
        public int $typeEnseignement = 0,
        public array $natures = [],
        /** Règle générale d'un type à natures : demandée explicitement, jamais déduite d'un oubli. */
        public bool $generale = false,
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        public string $codeMatricule = '',
        #[Assert\Length(max: 500, maxMessage: 'referentiel.trop_long')]
        public ?string $commentaire = null,
    ) {
    }
}
