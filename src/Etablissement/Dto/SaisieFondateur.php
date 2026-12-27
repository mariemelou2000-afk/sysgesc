<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use App\Etablissement\Sexe;
use App\Etablissement\TypePersonne;
use Symfony\Component\Validator\Constraints as Assert;

/** Les champs de l'autre type de personne sont ignorés (RG-35). */
final readonly class SaisieFondateur
{
    public function __construct(
        public ?TypePersonne $typePersonne = null,
        #[Assert\Length(max: 200, maxMessage: 'referentiel.trop_long')]
        public ?string $nom = null,
        public ?Sexe $sexe = null,
        #[Assert\Length(max: 150, maxMessage: 'referentiel.trop_long')]
        public ?string $profession = null,
        #[Assert\Length(max: 255, maxMessage: 'referentiel.trop_long')]
        public ?string $raisonSociale = null,
        #[Assert\Length(max: 200, maxMessage: 'referentiel.trop_long')]
        public ?string $representantLegal = null,
        #[Assert\Regex('/^\+?[0-9 ]{6,29}$/D', message: 'utilisateur.telephone')]
        public ?string $telephone = null,
        #[Assert\Email(message: 'email.invalide')]
        #[Assert\Length(max: 180, maxMessage: 'email.invalide')]
        public ?string $email = null,
        #[Assert\Length(max: 500, maxMessage: 'referentiel.trop_long')]
        public ?string $adresse = null,
    ) {
    }

    public function estVide(): bool
    {
        return null === $this->typePersonne && null === $this->sexe && '' === trim(
            $this->nom.$this->profession.$this->raisonSociale.$this->representantLegal.$this->telephone.$this->email.$this->adresse,
        );
    }
}
