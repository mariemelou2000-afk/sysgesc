<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Chefs ajoutés ou corrigés. Un chef enregistré et absent d'ici reste inchangé : aucun n'est supprimé (RG-36). */
final readonly class SaisieChefs
{
    /** @param list<SaisieChef> $chefs */
    public function __construct(
        #[Assert\Valid]
        #[Assert\Count(max: 50, maxMessage: 'referentiel.valeur_inconnue')]
        public array $chefs = [],
    ) {
    }

    public function corrige(): bool
    {
        return array_any($this->chefs, static fn (SaisieChef $c): bool => null !== $c->id);
    }
}
