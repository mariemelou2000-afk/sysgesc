<?php

declare(strict_types=1);

namespace App\Etablissement\Entity;

use App\Referentiel\Entity\Niveau;
use App\Referentiel\Entity\OptionNiveau;
use App\Referentiel\Entity\Specialite;
use Doctrine\ORM\Mapping as ORM;

/**
 * Niveau ouvert dans un établissement, seul ou avec une option ou une spécialité (RG-50, RG-51).
 * La base accepte deux niveaux seuls identiques (valeurs vides) : ClassesOuvertes les écarte, fiche verrouillée.
 */
#[ORM\Entity]
#[ORM\Table(name: 'classe_ouverte')]
#[ORM\UniqueConstraint(name: 'uniq_classe_ouverte', fields: ['etablissement', 'niveau', 'optionNiveau', 'specialite'])]
class ClasseOuverte
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Etablissement $etablissement,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Niveau $niveau,
        #[ORM\ManyToOne]
        private ?OptionNiveau $optionNiveau = null,
        #[ORM\ManyToOne]
        private ?Specialite $specialite = null,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEtablissement(): Etablissement
    {
        return $this->etablissement;
    }

    public function getNiveau(): Niveau
    {
        return $this->niveau;
    }

    public function getOptionNiveau(): ?OptionNiveau
    {
        return $this->optionNiveau;
    }

    public function getSpecialite(): ?Specialite
    {
        return $this->specialite;
    }

    /** Identifie la classe dans son établissement. */
    public function cle(): string
    {
        return self::composer((int) $this->niveau->getId(), $this->optionNiveau?->getId(), $this->specialite?->getId());
    }

    public static function composer(int $niveau, ?int $option, ?int $specialite): string
    {
        return $niveau.'-'.(int) $option.'-'.(int) $specialite;
    }
}
