<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Création, ouverture, extension. */
#[ORM\Entity]
#[ORM\Table(name: 'type_acte')]
class TypeActe extends Referentiel
{
    #[ORM\Column(options: ['default' => false])]
    public bool $obligatoireImmatriculation = false;
}
