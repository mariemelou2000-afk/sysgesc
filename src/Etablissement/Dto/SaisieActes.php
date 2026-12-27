<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Étape « Actes » (docs/07 §3). Une extension enregistrée et absente d'ici reste inchangée. */
final readonly class SaisieActes
{
    /** @param list<SaisieActe> $extensions */
    public function __construct(
        #[Assert\Valid]
        public SaisieActe $creation = new SaisieActe(),
        #[Assert\Valid]
        public SaisieActe $ouverture = new SaisieActe(),
        #[Assert\Valid]
        #[Assert\Count(max: 50, maxMessage: 'referentiel.valeur_inconnue')]
        public array $extensions = [],
    ) {
    }
}
