<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Étape 1 (docs/14 §3). */
final readonly class SaisieIdentification
{
    public function __construct(
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 60, maxMessage: 'referentiel.trop_long')]
        public string $matricule = '',
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 200, maxMessage: 'referentiel.trop_long')]
        public string $nom = '',
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 200, maxMessage: 'referentiel.trop_long')]
        public string $chef = '',
        #[Assert\Length(max: 150, maxMessage: 'referentiel.trop_long')]
        public string $reference = '',
        /** Piège : champ caché, qu'une personne laisse vide. */
        public string $siteWeb = '',
        public string $preuve = '',
    ) {
    }
}
