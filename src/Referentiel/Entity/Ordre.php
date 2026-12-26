<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use App\Referentiel\Secteur;
use Doctrine\ORM\Mapping as ORM;

/** Les ordres d'un même secteur peuvent partager un code (docs/12, 26/12/2026) : pas d'unicité en base. */
#[ORM\Entity]
#[ORM\Table(name: 'ordre')]
class Ordre extends Referentiel
{
    public function __construct(
        string $code,
        string $libelleFr,
        ?string $libelleEn,
        #[ORM\Column(length: 10)]
        public Secteur $secteur,
        #[ORM\Column(length: 1)]
        public string $codeMatricule,
    ) {
        parent::__construct($code, $libelleFr, $libelleEn);
    }
}
