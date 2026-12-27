<?php

declare(strict_types=1);

namespace App\Referentiel\Catalogue;

use App\Referentiel\Entity\Referentiel;

/** Une liste administrable : sa classe et ses colonnes, lues dans le modèle Doctrine. */
final readonly class Definition
{
    /**
     * @param class-string<Referentiel> $classe
     * @param array<string, Champ>      $champs par nom
     * @param list<string>              $portee propriétés qui délimitent l'ordre d'affichage : les arrondissements s'ordonnent dans leur département
     */
    public function __construct(
        public string $nom,
        public string $groupe,
        public string $classe,
        public array $champs,
        public array $portee,
        /** Éléments accessibles à l'utilisateur ; vide : tous. */
        public ?Limite $limite = null,
    ) {
    }

    public function limitee(?Limite $limite): self
    {
        return new self($this->nom, $this->groupe, $this->classe, $this->champs, $this->portee, $limite);
    }

    public function champ(string $propriete): Champ
    {
        foreach ($this->champs as $champ) {
            if ($champ->propriete === $propriete) {
                return $champ;
            }
        }
        throw new \LogicException("Colonne inconnue : $this->nom.$propriete");
    }
}
