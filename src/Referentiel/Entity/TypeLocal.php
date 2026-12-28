<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Locaux du profil. */
#[ORM\Entity]
#[ORM\Table(name: 'type_local')]
class TypeLocal extends Referentiel
{
    /** Se rattache à une spécialité (RG-110) ; élément livré, donc de code figé. */
    public const string ATELIER = 'ATELIER';

    #[ORM\Column(length: 64, nullable: true)]
    public ?string $groupe = null;
}
