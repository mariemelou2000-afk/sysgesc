<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** RG-21. */
#[ORM\Entity]
#[ORM\Table(name: 'raison_non_fonctionnel')]
class RaisonNonFonctionnel extends Referentiel
{
}
