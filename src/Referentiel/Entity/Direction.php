<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** DESG, DESTP, DEN. */
#[ORM\Entity]
#[ORM\Table(name: 'direction')]
class Direction extends Referentiel
{
    /** Codes cités par une règle (RG-45) ; éléments livrés, donc de code figé. */
    public const string DESG = 'DESG';
    public const string DESTP = 'DESTP';
}
