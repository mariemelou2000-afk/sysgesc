<?php

declare(strict_types=1);

namespace App\Referentiel\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Natures à ajouter à plusieurs spécialités, ou à leur retirer. */
final readonly class ClassementNatures
{
    public const string AJOUTER = 'ajouter';
    public const string RETIRER = 'retirer';

    /**
     * @param list<int> $specialites
     * @param list<int> $natures
     */
    public function __construct(
        #[Assert\Choice([self::AJOUTER, self::RETIRER], message: 'referentiel.valeur_inconnue')]
        public string $action = '',
        #[Assert\Count(min: 1, max: 2000, minMessage: 'classement.specialites_requises', maxMessage: 'classement.trop_de_specialites')]
        public array $specialites = [],
        #[Assert\Count(min: 1, minMessage: 'classement.natures_requises')]
        public array $natures = [],
    ) {
    }
}
