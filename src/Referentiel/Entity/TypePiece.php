<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** RG-03. */
#[ORM\Entity]
#[ORM\Table(name: 'type_piece')]
class TypePiece extends Referentiel
{
    #[ORM\Column(options: ['default' => false])]
    public bool $obligatoireValidation = false;
}
