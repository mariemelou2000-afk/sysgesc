<?php

declare(strict_types=1);

namespace App\Referentiel\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Élément saisi dans l'administration : toujours complet, à la création comme à la modification. */
final readonly class SaisieElement
{
    /** @param array<string, mixed> $champs colonnes propres à la liste, contrôlées par GestionReferentiels */
    public function __construct(
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 64, maxMessage: 'referentiel.trop_long')]
        #[Assert\Regex('/^[A-Z0-9]+(_[A-Z0-9]+)*$/D', message: 'referentiel.code_format')]
        public string $code = '',
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 255, maxMessage: 'referentiel.trop_long')]
        public string $libelleFr = '',
        #[Assert\Length(max: 255, maxMessage: 'referentiel.trop_long')]
        public ?string $libelleEn = null,
        public bool $actif = true,
        public bool $aVerifier = false,
        #[Assert\Length(max: 2000, maxMessage: 'referentiel.trop_long')]
        public ?string $note = null,
        public array $champs = [],
    ) {
    }
}
