<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** N'entre pas dans le matricule. */
#[ORM\Entity]
#[ORM\Table(name: 'regime')]
class Regime extends Referentiel
{
}
