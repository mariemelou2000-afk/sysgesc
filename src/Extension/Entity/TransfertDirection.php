<?php

declare(strict_types=1);

namespace App\Extension\Entity;

use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\Direction;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\Mapping as ORM;

/** Établissement passé d'une direction à une autre par une extension appliquée (RG-45). Jamais modifié. */
#[ORM\Entity]
#[ORM\Table(name: 'transfert_direction')]
class TransfertDirection
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private readonly Etablissement $etablissement,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'de_direction_id', nullable: false)]
        private readonly Direction $deDirection,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'vers_direction_id', nullable: false)]
        private readonly Direction $versDirection,
        #[ORM\OneToOne]
        #[ORM\JoinColumn(nullable: false)]
        private readonly Acte $acte,
        /** Qui a saisi l'acte ; qui l'a appliqué est noté dans l'acte. */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'initie_par_id', nullable: false)]
        private readonly Utilisateur $initiePar,
        #[ORM\Column]
        private readonly \DateTimeImmutable $dateTransfert,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEtablissement(): Etablissement
    {
        return $this->etablissement;
    }

    public function getDeDirection(): Direction
    {
        return $this->deDirection;
    }

    public function getVersDirection(): Direction
    {
        return $this->versDirection;
    }

    public function getActe(): Acte
    {
        return $this->acte;
    }

    public function getInitiePar(): Utilisateur
    {
        return $this->initiePar;
    }

    public function getDateTransfert(): \DateTimeImmutable
    {
        return $this->dateTransfert;
    }
}
