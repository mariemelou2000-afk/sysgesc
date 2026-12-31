<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Réponse à une commodité : une valeur selon son type, ou plusieurs éléments de sa liste. */
final readonly class SaisieReponse
{
    public function __construct(
        public int $commodite,
        public ?bool $bool = null,
        #[Assert\Range(notInRangeMessage: 'nombre.limites', min: 0, max: 99999999)]
        public ?int $nombre = null,
        /** @var list<int> identifiants dans la liste de la commodité */
        public array $choix = [],
        /** Texte de « Autres (à préciser) ». */
        #[Assert\Length(max: 255, maxMessage: 'referentiel.trop_long')]
        public ?string $precision = null,
    ) {
    }
}
