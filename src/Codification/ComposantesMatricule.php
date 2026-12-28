<?php

declare(strict_types=1);

namespace App\Codification;

use App\Commun\Erreur\ErreurMetier;

/** Les huit blocs du matricule (docs/06 §1). */
final readonly class ComposantesMatricule
{
    /** Taille de la colonne : la longueur habituelle est de 16 ou 17. */
    private const int LONGUEUR_MAXIMALE = 20;
    /** Années que la formule sait coder sur trois chiffres. */
    public const int PREMIERE_ANNEE = 1900;
    public const int DERNIERE_ANNEE = 2899;

    public function __construct(
        public string $localisation,
        public string $ordre,
        public string $type,
        public string $sousSysteme,
        public string $mode,
        public string $cycles,
        public int $numero,
        public int $annee,
    ) {
    }

    /** Siècle moins 19, puis l'année sur deux chiffres (docs/06 §2). */
    public static function codeAnnee(int $annee): string
    {
        if ($annee < self::PREMIERE_ANNEE || $annee > self::DERNIERE_ANNEE) {
            throw new \InvalidArgumentException("Année sans code : $annee.");
        }

        return intdiv($annee, 100) - 19 .\sprintf('%02d', $annee % 100);
    }

    /** E06 : une longueur excessive vient de la configuration des codes. */
    public function matricule(): string
    {
        $matricule = $this->localisation.$this->ordre.$this->type.$this->sousSysteme.$this->mode.$this->cycles
            .\sprintf('%04d', $this->numero).self::codeAnnee($this->annee);
        if (\strlen($matricule) > self::LONGUEUR_MAXIMALE) {
            throw new ErreurMetier('matricule.trop_long', ['matricule' => $matricule, 'maximum' => self::LONGUEUR_MAXIMALE], 409);
        }

        return $matricule;
    }
}
