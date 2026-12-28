<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** N'entre pas dans le matricule. */
#[ORM\Entity]
#[ORM\Table(name: 'regime')]
class Regime extends Referentiel
{
    /** Reçoit des internes : les commodités de l'internat lui sont demandées. */
    #[ORM\Column(options: ['default' => false])]
    public bool $internat = false;
}
