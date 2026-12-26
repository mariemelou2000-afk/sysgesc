<?php

declare(strict_types=1);

namespace App\Utilisateur\Dto;

use App\Utilisateur\Securite\MotDePasseFort;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class NouveauMotDePasse
{
    public function __construct(
        #[Assert\NotBlank(message: 'mot_de_passe.lien_requis')]
        public string $jeton = '',
        #[\SensitiveParameter]
        #[MotDePasseFort]
        public string $motDePasse = '',
    ) {
    }
}
