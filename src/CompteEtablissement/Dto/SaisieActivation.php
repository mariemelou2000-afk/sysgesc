<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Dto;

use App\Utilisateur\Securite\MotDePasseFort;
use Symfony\Component\Validator\Constraints as Assert;

/** Lien d'une demande approuvée : le titulaire choisit son mot de passe. */
final readonly class SaisieActivation
{
    public function __construct(
        #[\SensitiveParameter]
        #[Assert\NotBlank]
        public string $jeton = '',
        #[\SensitiveParameter]
        #[MotDePasseFort]
        public string $motDePasse = '',
    ) {
    }
}
