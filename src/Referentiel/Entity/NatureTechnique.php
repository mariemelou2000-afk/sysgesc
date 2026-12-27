<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** RG-41. */
#[ORM\Entity]
#[ORM\Table(name: 'nature_technique')]
class NatureTechnique extends Referentiel
{
}
