<?php

declare(strict_types=1);

namespace App\Etablissement\Entity;

use App\Etablissement\Sexe;
use App\Etablissement\TypePersonne;
use Doctrine\ORM\Mapping as ORM;

/** Fondateur courant ; les précédents sont dans le journal d'audit (docs/04 §4). Données personnelles. */
#[ORM\Entity]
#[ORM\Table(name: 'fondateur')]
class Fondateur
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 10)]
    private TypePersonne $typePersonne;

    /** Personne physique. */
    #[ORM\Column(length: 200, nullable: true)]
    private ?string $nom = null;

    #[ORM\Column(length: 1, nullable: true)]
    private ?Sexe $sexe = null;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $profession = null;

    /** Personne morale. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $raisonSociale = null;

    #[ORM\Column(length: 200, nullable: true)]
    private ?string $representantLegal = null;

    /** Personne morale : ceux du groupe (RG-35). */
    #[ORM\Column(length: 30, nullable: true)]
    public ?string $telephone = null;

    #[ORM\Column(length: 180, nullable: true)]
    public ?string $email = null;

    #[ORM\Column(length: 500, nullable: true)]
    public ?string $adresse = null;

    public function __construct(
        #[ORM\OneToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Etablissement $etablissement,
    ) {
    }

    public function definirPersonnePhysique(string $nom, ?Sexe $sexe, ?string $profession): void
    {
        $this->typePersonne = TypePersonne::Physique;
        $this->nom = $nom;
        $this->sexe = $sexe;
        $this->profession = $profession;
        $this->raisonSociale = $this->representantLegal = null;
    }

    public function definirPersonneMorale(string $raisonSociale, ?string $representantLegal): void
    {
        $this->typePersonne = TypePersonne::Morale;
        $this->raisonSociale = $raisonSociale;
        $this->representantLegal = $representantLegal;
        $this->nom = $this->profession = null;
        $this->sexe = null;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEtablissement(): Etablissement
    {
        return $this->etablissement;
    }

    public function getTypePersonne(): TypePersonne
    {
        return $this->typePersonne;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function getSexe(): ?Sexe
    {
        return $this->sexe;
    }

    public function getProfession(): ?string
    {
        return $this->profession;
    }

    public function getRaisonSociale(): ?string
    {
        return $this->raisonSociale;
    }

    public function getRepresentantLegal(): ?string
    {
        return $this->representantLegal;
    }
}
