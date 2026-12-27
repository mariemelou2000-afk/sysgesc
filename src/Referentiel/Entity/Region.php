<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Le code du matricule des arrondissements commence par celui de la région. */
#[ORM\Entity]
#[ORM\Table(name: 'region')]
class Region extends Referentiel
{
    #[ORM\Column(length: 10, nullable: true)]
    public ?string $codeStatExcel = null;

    public function __construct(
        string $code,
        string $libelleFr,
        ?string $libelleEn,
        #[ORM\Column(length: 1, unique: true)]
        public string $codeMatricule,
    ) {
        parent::__construct($code, $libelleFr, $libelleEn);
    }
}
