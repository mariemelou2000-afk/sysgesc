<?php

declare(strict_types=1);

namespace App\Attestation\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class DemandeAttestation
{
    public function __construct(
        /** Saisie libre (RG-80, docs/12 C2). */
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 150, maxMessage: 'referentiel.trop_long')]
        public string $numero = '',
        /** AAAA-MM-JJ ; vide : à compléter à la main. */
        public ?string $date = null,
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 100, maxMessage: 'referentiel.trop_long')]
        public string $ville = '',
        public ?int $unite = null,
        /** RN : modifiable à la première attestation seulement (RG-15) ; ensuite, une autre valeur est refusée. */
        #[Assert\Length(max: 20, maxMessage: 'referentiel.trop_long')]
        public ?string $numero_rn = null,
        public ?string $date_rn = null,
    ) {
    }
}
