<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Détermine la direction propriétaire (RG-40). */
#[ORM\Entity]
#[ORM\Table(name: 'type_enseignement')]
class TypeEnseignement extends Referentiel
{
    /** Code cité par une règle (RG-45) ; élément livré, donc de code figé. */
    public const string GENERAL = 'GENERAL';
    public const string POLYVALENT = 'POLYVALENT';

    #[ORM\Column(options: ['default' => false])]
    public bool $necessiteNatures = false;

    #[ORM\Column(options: ['default' => false])]
    public bool $necessiteBranche = false;

    /** @var Collection<int, FamilleNiveau> */
    #[ORM\ManyToMany(targetEntity: FamilleNiveau::class)]
    #[ORM\JoinTable(name: 'type_enseignement_famille')]
    #[ORM\JoinColumn(name: 'type_enseignement_id')]
    #[ORM\InverseJoinColumn(name: 'famille_niveau_id', onDelete: 'RESTRICT')]
    public Collection $familles;

    public function __construct(
        string $code,
        string $libelleFr,
        ?string $libelleEn,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public Direction $direction,
    ) {
        parent::__construct($code, $libelleFr, $libelleEn);
        $this->familles = new ArrayCollection();
    }
}
