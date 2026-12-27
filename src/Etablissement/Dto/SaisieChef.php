<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SaisieChef
{
    public function __construct(
        /** Chef déjà enregistré, à corriger ; vide : nouveau. */
        public ?int $id = null,
        #[Assert\Length(max: 200, maxMessage: 'referentiel.trop_long')]
        public ?string $nom = null,
        /** AAAA-MM-JJ */
        public ?string $datePriseFonction = null,
        #[Assert\Regex('/^\+?[0-9 ]{6,29}$/D', message: 'utilisateur.telephone')]
        public ?string $telephone = null,
        #[Assert\Email(message: 'email.invalide')]
        #[Assert\Length(max: 180, maxMessage: 'email.invalide')]
        public ?string $email = null,
    ) {
    }

    public function estVide(): bool
    {
        return null === $this->id && '' === trim($this->nom.$this->datePriseFonction.$this->telephone.$this->email);
    }
}
