<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Cycles offerts, tels que codés dans le matricule. */
#[ORM\Entity]
#[ORM\Table(name: 'cycle')]
class Cycle extends Referentiel
{
    public function __construct(
        string $code,
        string $libelleFr,
        ?string $libelleEn,
        #[ORM\Column(length: 2, unique: true)]
        public string $codeMatricule,
    ) {
        parent::__construct($code, $libelleFr, $libelleEn);
    }
}
