<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** RG-03. */
#[ORM\Entity]
#[ORM\Table(name: 'type_piece')]
class TypePiece extends Referentiel
{
    /** Scan de l'attestation : déposé depuis l'attestation seulement, jamais avec les autres pièces. */
    public const string ATTESTATION_SIGNEE = 'ATTESTATION_SIGNEE';

    #[ORM\Column(options: ['default' => false])]
    public bool $obligatoireValidation = false;
}
