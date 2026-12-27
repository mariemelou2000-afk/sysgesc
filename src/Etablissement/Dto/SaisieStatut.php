<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SaisieStatut
{
    public function __construct(
        public ?int $statut = null,
        /** AAAA-MM-JJ */
        public ?string $depuis = null,
        public ?int $raison = null,
        #[Assert\Length(max: 500, maxMessage: 'referentiel.trop_long')]
        public ?string $raisonAutre = null,
    ) {
    }
}
