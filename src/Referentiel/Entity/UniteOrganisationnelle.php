<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use App\Referentiel\Secteur;
use Doctrine\ORM\Mapping as ORM;

/** Sous-direction ou service d'une direction (docs/04 §5) ; sert à l'en-tête de l'attestation (docs/09). */
#[ORM\Entity]
#[ORM\Table(name: 'unite_organisationnelle')]
class UniteOrganisationnelle extends Referentiel
{
    /** Vide : rattachée directement à la direction. */
    #[ORM\ManyToOne(targetEntity: self::class)]
    public ?self $parent = null;

    #[ORM\Column(length: 40, nullable: true)]
    public ?string $sigle = null;

    #[ORM\Column(length: 10, nullable: true)]
    public ?Secteur $secteur = null;

    public function __construct(
        string $code,
        string $libelleFr,
        ?string $libelleEn,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public Direction $direction,
    ) {
        parent::__construct($code, $libelleFr, $libelleEn);
    }
}
