<?php

declare(strict_types=1);

namespace App\Referentiel\Catalogue;

use App\Referentiel\Entity\Referentiel;

/** Colonne propre à une liste, en plus du gabarit R. */
final readonly class Champ
{
    public const string CODE_MATRICULE = 'code_matricule';

    public function __construct(
        /** Nom dans l'API et clé de traduction. */
        public string $nom,
        public string $propriete,
        public TypeChamp $type,
        public bool $requis,
        public ?int $longueur = null,
        /** Liste liée. */
        public ?string $liste = null,
        /** @var class-string<Referentiel>|null */
        public ?string $classeLiee = null,
        /** @var class-string<\BackedEnum>|null */
        public ?string $enumeration = null,
    ) {
    }

    public function estCodeMatricule(): bool
    {
        return self::CODE_MATRICULE === $this->nom;
    }
}
