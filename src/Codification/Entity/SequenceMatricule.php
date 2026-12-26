<?php

declare(strict_types=1);

namespace App\Codification\Entity;

use App\Codification\OrigineSequence;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Séquence nationale du numéro d'ordre : une seule ligne (RG-13). Son initialisation relève de US-017. */
#[ORM\Entity]
#[ORM\Table(name: 'sequence_matricule')]
class SequenceMatricule
{
    public const int ID = 1;

    #[ORM\Id]
    #[ORM\Column]
    private int $id = self::ID;

    /** Dernier numéro attribué. */
    #[ORM\Column(type: Types::SMALLINT)]
    private int $derniereValeur = 0;

    #[ORM\Column(options: ['default' => false])]
    private bool $initialisee = false;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'initialisee_par_id')]
    private ?Utilisateur $initialiseePar = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $initialiseeLe = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?OrigineSequence $origine = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $motif = null;

    public function getId(): int
    {
        return $this->id;
    }

    public function getDerniereValeur(): int
    {
        return $this->derniereValeur;
    }

    public function estInitialisee(): bool
    {
        return $this->initialisee;
    }

    public function getInitialiseePar(): ?Utilisateur
    {
        return $this->initialiseePar;
    }

    public function getInitialiseeLe(): ?\DateTimeImmutable
    {
        return $this->initialiseeLe;
    }

    public function getOrigine(): ?OrigineSequence
    {
        return $this->origine;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }
}
