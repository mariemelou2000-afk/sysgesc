<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Toutes les réponses : ce qui est absent d'ici redevient « non renseigné ». */
final readonly class SaisieEquipements
{
    /**
     * @param list<SaisieReponse> $commodites
     * @param list<SaisieLocal>   $locaux
     */
    public function __construct(
        #[Assert\Valid]
        #[Assert\Count(max: 500, maxMessage: 'referentiel.valeur_inconnue')]
        public array $commodites,
        #[Assert\Valid]
        #[Assert\Count(max: 500, maxMessage: 'referentiel.valeur_inconnue')]
        public array $locaux,
    ) {
    }
}
