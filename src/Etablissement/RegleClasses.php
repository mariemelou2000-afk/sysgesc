<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Referentiel\Entity\FamilleNiveau;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Niveau;
use App\Referentiel\Entity\OptionNiveau;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\TypeEnseignement;

/**
 * Classes qu'un établissement peut ouvrir (RG-42, RG-50, RG-51). Seule définition de la règle : elle sert à proposer,
 * à contrôler une saisie, et à refuser un changement qui rendrait fausse une classe déjà déclarée.
 * Les cycles n'y entrent pas (docs/12, 28/12/2026).
 */
final readonly class RegleClasses
{
    /** @param iterable<NatureTechnique> $natures */
    public function __construct(
        private TypeEnseignement $type,
        private ?SousSysteme $sousSysteme,
        private iterable $natures,
    ) {
    }

    public function admetNiveau(Niveau $niveau): bool
    {
        return $this->type->familles->contains($niveau->familleNiveau) && (
            null === $niveau->sousSysteme
            || $niveau->sousSysteme === $this->sousSysteme
            || SousSysteme::BILINGUE === $this->sousSysteme?->getCode()
        );
    }

    /** Un niveau de l'enseignement technique s'ouvre toujours avec une spécialité ; les autres, seuls ou avec une option. */
    public static function parSpecialite(Niveau $niveau): bool
    {
        return FamilleNiveau::TECHNIQUE === $niveau->familleNiveau->getCode();
    }

    public static function admetOption(Niveau $niveau, OptionNiveau $option): bool
    {
        return !self::parSpecialite($niveau) && ($option->getNiveau() === $niveau || $option->getFamilleNiveau() === $niveau->familleNiveau);
    }

    public function admetSpecialite(Specialite $specialite): bool
    {
        foreach ($this->natures as $nature) {
            if ($specialite->natures->contains($nature)) {
                return true;
            }
        }

        return false;
    }

    public function admet(Niveau $niveau, ?OptionNiveau $option, ?Specialite $specialite): bool
    {
        if (!$this->admetNiveau($niveau)) {
            return false;
        }
        if (self::parSpecialite($niveau)) {
            return null === $option && null !== $specialite && $this->admetSpecialite($specialite);
        }

        return null === $specialite && (null === $option || self::admetOption($niveau, $option));
    }
}
