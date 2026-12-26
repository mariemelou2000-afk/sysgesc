<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Son code n'entre pas dans le matricule (referentiels/README.md, point 5). */
#[ORM\Entity]
#[ORM\Table(name: 'departement')]
class Departement extends Referentiel
{
    #[ORM\Column(length: 2, unique: true, nullable: true)]
    public ?string $codeMatricule = null;

    public function __construct(
        string $code,
        string $libelleFr,
        ?string $libelleEn,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public Region $region,
    ) {
        parent::__construct($code, $libelleFr, $libelleEn);
    }
}
