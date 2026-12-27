<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** DESG, DESTP, DEN. */
#[ORM\Entity]
#[ORM\Table(name: 'direction')]
class Direction extends Referentiel
{
}
