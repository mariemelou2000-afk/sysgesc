<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Série ou option : propre à un niveau, ou commune à tous les niveaux d'une famille (jamais les deux). */
#[ORM\Entity]
#[ORM\Table(name: 'option_niveau')]
class OptionNiveau extends Referentiel
{
    #[ORM\ManyToOne]
    private ?Niveau $niveau = null;

    #[ORM\ManyToOne]
    private ?FamilleNiveau $familleNiveau = null;

    public function __construct(string $code, string $libelleFr, ?string $libelleEn, Niveau|FamilleNiveau $portee)
    {
        parent::__construct($code, $libelleFr, $libelleEn);
        $this->definirPortee($portee);
    }

    public function definirPortee(Niveau|FamilleNiveau $portee): void
    {
        $this->niveau = $portee instanceof Niveau ? $portee : null;
        $this->familleNiveau = $portee instanceof FamilleNiveau ? $portee : null;
    }

    public function getNiveau(): ?Niveau
    {
        return $this->niveau;
    }

    public function getFamilleNiveau(): ?FamilleNiveau
    {
        return $this->familleNiveau;
    }
}
