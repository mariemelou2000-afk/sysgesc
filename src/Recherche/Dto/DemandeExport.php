<?php

declare(strict_types=1);

namespace App\Recherche\Dto;

use App\Recherche\Export\FormatExport;
use Symfony\Component\Validator\Constraints as Assert;

/** Export d'une recherche, ou d'une sélection ; sans colonnes, celles que le compte a choisies pour la liste. */
final readonly class DemandeExport
{
    public function __construct(
        public FormatExport $format,
        #[Assert\Valid]
        public DemandeRecherche $recherche = new DemandeRecherche(),
    ) {
    }
}
