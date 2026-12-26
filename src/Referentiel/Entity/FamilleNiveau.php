<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Regroupe les niveaux par enseignement (RG-50). */
#[ORM\Entity]
#[ORM\Table(name: 'famille_niveau')]
class FamilleNiveau extends Referentiel
{
}
