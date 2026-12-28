<?php

declare(strict_types=1);

namespace App\Immatriculation\Dto;

use App\Codification\BlocMatricule;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CorrectionMatricule
{
    /** @param list<BlocMatricule> $blocs parties fausses, à recalculer d'après la fiche */
    public function __construct(
        /** Matricule affiché par l'aperçu : la correction est refusée si le calcul donne autre chose entre-temps. */
        #[Assert\NotBlank(message: 'referentiel.requis')]
        public string $matricule = '',
        public ?int $annee = null,
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 1000, maxMessage: 'referentiel.trop_long')]
        public string $motif = '',
        public array $blocs = [],
    ) {
    }
}
