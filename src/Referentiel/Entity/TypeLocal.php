<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Locaux du profil. */
#[ORM\Entity]
#[ORM\Table(name: 'type_local')]
class TypeLocal extends Referentiel
{
    #[ORM\Column(length: 64, nullable: true)]
    public ?string $groupe = null;
}
