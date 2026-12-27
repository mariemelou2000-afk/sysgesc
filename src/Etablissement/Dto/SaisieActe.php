<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SaisieActe
{
    public function __construct(
        #[Assert\Length(max: 150, maxMessage: 'referentiel.trop_long')]
        public ?string $reference = null,
        /** AAAA-MM-JJ */
        public ?string $date = null,
        #[Assert\Length(max: 1000, maxMessage: 'referentiel.trop_long')]
        public ?string $objet = null,
        /** Pièce déjà envoyée pour cet établissement. */
        public ?int $piece = null,
        /** Extension déjà enregistrée ; vide : nouvelle. Sans effet pour la création et l'ouverture. */
        public ?int $id = null,
        /** Extension seulement. */
        public ?int $typeExtension = null,
    ) {
    }

    public function estVide(): bool
    {
        return '' === trim($this->reference.$this->date.$this->objet) && null === $this->piece;
    }
}
