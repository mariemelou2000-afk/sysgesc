<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Dto;

use App\Commun\Langue\Langue;
use App\Utilisateur\Securite\MotDePasseFort;
use Symfony\Component\Validator\Constraints as Assert;

/** Étape 3 (docs/14 §3). */
final readonly class SaisieCompte
{
    public function __construct(
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 100, maxMessage: 'referentiel.trop_long')]
        public string $nom = '',
        #[Assert\Length(max: 100, maxMessage: 'referentiel.trop_long')]
        public ?string $prenom = null,
        #[Assert\NotBlank(message: 'email.requis')]
        #[Assert\Email(message: 'email.invalide')]
        #[Assert\Length(max: 180, maxMessage: 'email.invalide')]
        public string $email = '',
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Regex('/^(?:\+?[0-9 ]{6,29})?$/D', message: 'utilisateur.telephone')]
        public string $telephone = '',
        #[\SensitiveParameter]
        #[MotDePasseFort]
        public string $motDePasse = '',
        public Langue $langue = Langue::PAR_DEFAUT,
        #[Assert\IsTrue(message: 'inscription.conditions_requises')]
        public bool $conditions = false,
    ) {
    }
}
