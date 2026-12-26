<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Urbaine ou rurale. */
#[ORM\Entity]
#[ORM\Table(name: 'zone')]
class Zone extends Referentiel
{
}
