<?php

declare(strict_types=1);

namespace App\Import\Dto;

use App\Import\Rapprochement\Listes;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SaisieAlias
{
    public function __construct(
        #[Assert\Choice(callback: [self::class, 'listes'], message: 'referentiel.valeur_inconnue')]
        public string $liste = '',
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 150, maxMessage: 'referentiel.trop_long')]
        public string $alias = '',
        /** Identifiant de l'élément désigné. */
        #[Assert\NotNull(message: 'referentiel.requis')]
        public ?int $cible = null,
        #[Assert\Length(max: 500, maxMessage: 'referentiel.trop_long')]
        public ?string $note = null,
    ) {
    }

    /** @return list<string> */
    public static function listes(): array
    {
        return array_keys(Listes::CLASSES);
    }
}
