<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Sans code, il peut exister mais bloque la génération du matricule (E02, RG-14). */
#[ORM\Entity]
#[ORM\Table(name: 'arrondissement')]
class Arrondissement extends Referentiel
{
    #[ORM\Column(length: 3, unique: true, nullable: true)]
    public ?string $codeMatricule = null;

    public function __construct(
        string $code,
        string $libelleFr,
        ?string $libelleEn,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public Departement $departement,
    ) {
        parent::__construct($code, $libelleFr, $libelleEn);
    }
}
