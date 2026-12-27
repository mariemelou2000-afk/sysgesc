<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Modifiables aussi par le compte établissement (docs/03 §3 bis). */
final readonly class SaisieContacts
{
    public function __construct(
        #[Assert\Length(max: 500, maxMessage: 'referentiel.trop_long')]
        public ?string $adresse = null,
        #[Assert\Regex('/^\+?[0-9 ]{6,29}$/D', message: 'utilisateur.telephone')]
        public ?string $telephone = null,
        #[Assert\Email(message: 'email.invalide')]
        #[Assert\Length(max: 180, maxMessage: 'email.invalide')]
        public ?string $email = null,
        #[Assert\Url(message: 'etablissement.site_web', protocols: ['http', 'https'], requireTld: true)]
        #[Assert\Length(max: 255, maxMessage: 'referentiel.trop_long')]
        public ?string $siteWeb = null,
    ) {
    }
}
