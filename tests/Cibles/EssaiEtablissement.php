<?php

declare(strict_types=1);

namespace App\Tests\Cibles;

use App\Acces\CibleProtegee;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Secteur;
use Doctrine\ORM\Mapping as ORM;

/**
 * Établissement simulé (docs/11, dépendances entre jalons) : les vraies fiches arrivent avec US-030.
 * Hors du dossier des entités de test : sa table n'existe que dans FiltrePerimetreTest.
 */
#[ORM\Entity]
#[ORM\Table(name: 'essai_etablissement')]
class EssaiEtablissement implements CibleProtegee
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public TypeEnseignement $typeEnseignement,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public Ordre $ordre,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public Direction $directionCourante,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public Direction $directionCreation,
        #[ORM\ManyToOne]
        public ?Branche $branche = null,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDirectionCourante(): Direction
    {
        return $this->directionCourante;
    }

    public function getDirectionCreation(): Direction
    {
        return $this->directionCreation;
    }

    public function getSecteur(): Secteur
    {
        return $this->ordre->secteur;
    }

    public function getBranche(): ?Branche
    {
        return $this->branche;
    }

    public function getTypeEnseignement(): TypeEnseignement
    {
        return $this->typeEnseignement;
    }
}
