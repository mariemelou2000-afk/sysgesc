<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Dto;

use App\Commun\Langue\Langue;
use Symfony\Component\Validator\Constraints as Assert;

/** Demande manuelle (docs/14 §4) : tout se saisit, même ce qui manque au dossier. */
final readonly class SaisieDemande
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
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 100, maxMessage: 'referentiel.trop_long')]
        public string $demandeurNom = '',
        #[Assert\Length(max: 100, maxMessage: 'referentiel.trop_long')]
        public ?string $demandeurPrenom = null,
        #[Assert\NotBlank(message: 'email.requis')]
        #[Assert\Email(message: 'email.invalide')]
        #[Assert\Length(max: 180, maxMessage: 'email.invalide')]
        public string $email = '',
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Regex('/^(?:\+?[0-9 ]{6,29})?$/D', message: 'utilisateur.telephone')]
        public string $telephone = '',
        public Langue $langue = Langue::PAR_DEFAUT,
        #[Assert\IsTrue(message: 'inscription.conditions_requises')]
        public bool $conditions = false,
        public string $siteWeb = '',
        public string $preuve = '',
    ) {
    }

    public function identification(): SaisieIdentification
    {
        return new SaisieIdentification($this->matricule, $this->nom, $this->chef, $this->reference);
    }
}
