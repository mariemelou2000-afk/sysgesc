<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Toutes les classes ouvertes : une classe absente d'ici n'est plus déclarée. */
final readonly class SaisieClasses
{
    /** @param list<SaisieClasse> $classes */
    public function __construct(
        #[Assert\Count(max: 2000, maxMessage: 'referentiel.valeur_inconnue')]
        public array $classes,
    ) {
    }
}
