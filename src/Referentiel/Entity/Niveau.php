<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Année d'études. */
#[ORM\Entity]
#[ORM\Table(name: 'niveau')]
class Niveau extends Referentiel
{
    /** Vide : tous les sous-systèmes (cas du normal). */
    #[ORM\ManyToOne]
    public ?SousSysteme $sousSysteme = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public ?int $cycleNumero = null;

    public function __construct(
        string $code,
        string $libelleFr,
        ?string $libelleEn,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public FamilleNiveau $familleNiveau,
    ) {
        parent::__construct($code, $libelleFr, $libelleEn);
    }
}
