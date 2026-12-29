<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** RG-20 à RG-22. */
#[ORM\Entity]
#[ORM\Table(name: 'statut_etablissement')]
class StatutEtablissement extends Referentiel
{
    /** Seul statut qui permet un compte établissement (RG-125). */
    public const string OUVERT_FONCTIONNEL = 'OUVERT_FONCTIONNEL';

    #[ORM\Column(options: ['default' => false])]
    public bool $defautCreation = false;

    #[ORM\Column(options: ['default' => false])]
    public bool $selectionnableCreation = false;

    #[ORM\Column(options: ['default' => false])]
    public bool $raisonRequise = false;

    /** Écarté de la recherche de proximité, sauf demande contraire (RG-109). */
    #[ORM\Column(options: ['default' => false])]
    public bool $excluProximite = false;
}
