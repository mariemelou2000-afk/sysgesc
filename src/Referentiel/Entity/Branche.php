<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Subdivision d'un type d'enseignement (RG-44). */
#[ORM\Entity]
#[ORM\Table(name: 'branche')]
class Branche extends Referentiel
{
    public function __construct(
        string $code,
        string $libelleFr,
        ?string $libelleEn,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public TypeEnseignement $typeEnseignement,
    ) {
        parent::__construct($code, $libelleFr, $libelleEn);
    }
}
