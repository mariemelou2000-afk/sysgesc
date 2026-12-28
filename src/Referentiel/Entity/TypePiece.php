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
    /** Arrêtés relus avant l'attribution du matricule. */
    public const array ARRETES_VALIDES = ['ARRETE_CREATION', 'ARRETE_OUVERTURE'];

    #[ORM\Column(options: ['default' => false])]
    public bool $obligatoireValidation = false;
}
