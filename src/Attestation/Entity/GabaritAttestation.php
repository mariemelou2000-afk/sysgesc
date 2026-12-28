<?php

declare(strict_types=1);

namespace App\Attestation\Entity;

use App\Fichier\FichierDepose;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Secteur;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\Mapping as ORM;

/** Modèle Word d'une direction et d'un secteur (docs/09 §2). Un nouveau dépôt remplace l'actif, qui reste archivé. */
#[ORM\Entity]
#[ORM\Table(name: 'gabarit_attestation')]
#[ORM\UniqueConstraint(name: 'uniq_gabarit_version', fields: ['direction', 'secteur', 'version'])]
class GabaritAttestation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private bool $actif = true;

    #[ORM\Column(length: 255)]
    private string $fichierDocx;

    #[ORM\Column(length: 255)]
    private string $nomOriginal;

    #[ORM\Column(length: 64)]
    private string $empreinte;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Direction $direction,
        #[ORM\Column(length: 10)]
        private Secteur $secteur,
        #[ORM\Column]
        private int $version,
        FichierDepose $depose,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'cree_par_id', nullable: false)]
        private Utilisateur $creePar,
        #[ORM\Column]
        private \DateTimeImmutable $creeLe,
    ) {
        $this->fichierDocx = $depose->chemin;
        $this->nomOriginal = $depose->nom;
        $this->empreinte = $depose->empreinte;
    }

    public function archiver(): void
    {
        $this->actif = false;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function estActif(): bool
    {
        return $this->actif;
    }

    public function getFichierDocx(): string
    {
        return $this->fichierDocx;
    }

    public function getNomOriginal(): string
    {
        return $this->nomOriginal;
    }

    public function getEmpreinte(): string
    {
        return $this->empreinte;
    }

    public function getDirection(): Direction
    {
        return $this->direction;
    }

    public function getSecteur(): Secteur
    {
        return $this->secteur;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getCreePar(): Utilisateur
    {
        return $this->creePar;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
