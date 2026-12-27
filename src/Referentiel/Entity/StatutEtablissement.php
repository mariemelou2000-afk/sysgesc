<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** RG-20 à RG-22. */
#[ORM\Entity]
#[ORM\Table(name: 'statut_etablissement')]
class StatutEtablissement extends Referentiel
{
    #[ORM\Column(options: ['default' => false])]
    public bool $defautCreation = false;

    #[ORM\Column(options: ['default' => false])]
    public bool $selectionnableCreation = false;

    #[ORM\Column(options: ['default' => false])]
    public bool $raisonRequise = false;
}
