<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Filière de l'enseignement technique (RG-42). */
#[ORM\Entity]
#[ORM\Table(name: 'specialite')]
class Specialite extends Referentiel
{
    #[ORM\Column(length: 30, nullable: true)]
    public ?string $acronymeEn = null;

    #[ORM\Column(length: 30, nullable: true)]
    public ?string $familleExcel = null;

    /** @var Collection<int, NatureTechnique> */
    #[ORM\ManyToMany(targetEntity: NatureTechnique::class)]
    #[ORM\JoinTable(name: 'specialite_nature')]
    #[ORM\JoinColumn(name: 'specialite_id')]
    #[ORM\InverseJoinColumn(name: 'nature_technique_id', onDelete: 'RESTRICT')]
    public Collection $natures;

    public function __construct(
        string $code,
        string $libelleFr,
        ?string $libelleEn,
        #[ORM\Column(length: 30)]
        public string $acronymeFr,
    ) {
        parent::__construct($code, $libelleFr, $libelleEn);
        $this->natures = new ArrayCollection();
    }
}
