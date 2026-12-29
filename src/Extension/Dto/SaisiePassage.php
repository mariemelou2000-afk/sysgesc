<?php

declare(strict_types=1);

namespace App\Extension\Dto;

use App\Fichier\Reception;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Validator\Constraints as Assert;

/** Formulaire « multipart/form-data » : l'arrêté scanné part avec sa saisie. */
final readonly class SaisiePassage
{
    /** @param list<int> $natures */
    public function __construct(
        /** Désigne l'établissement ; sans effet une fois l'extension enregistrée. */
        #[Assert\Length(max: 50, maxMessage: 'referentiel.trop_long')]
        public string $matricule,
        #[Assert\Length(max: 150, maxMessage: 'referentiel.trop_long')]
        public string $reference,
        /** AAAA-MM-JJ */
        public string $date,
        #[Assert\Length(max: 1000, maxMessage: 'referentiel.trop_long')]
        public string $objet,
        #[Assert\Count(max: 50, maxMessage: 'referentiel.valeur_inconnue')]
        public array $natures,
        public ?UploadedFile $fichier,
    ) {
    }

    public static function lire(Request $requete): self
    {
        // Avant tout : au-delà de la taille permise, PHP vide aussi les autres champs.
        $fichier = Reception::fichier($requete);
        $champs = $requete->request;

        return new self(
            $champs->getString('matricule'), $champs->getString('reference'), $champs->getString('date'), $champs->getString('objet'),
            array_values(array_unique(array_map(static fn (mixed $id): int => \is_string($id) && ctype_digit($id) ? (int) $id : 0, $champs->all('natures')))),
            $fichier,
        );
    }
}
