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
        /** Ce que l'extension change, selon l'effet de son type ; le reste est ignoré. */
        public ?int $cycle = null,
        public ?int $sousSysteme = null,
        /** @var list<int> natures ajoutées */
        #[Assert\Count(max: 50, maxMessage: 'referentiel.valeur_inconnue')]
        public array $natures = [],
    ) {
    }

    /** Une pièce seule ne fait pas un acte : elle reste avec les pièces de la fiche, le dossier est incomplet (RG-05). */
    public function estVide(): bool
    {
        return '' === trim($this->reference.$this->date.$this->objet);
    }
}
