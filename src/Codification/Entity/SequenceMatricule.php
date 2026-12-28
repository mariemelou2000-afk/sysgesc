<?php

declare(strict_types=1);

namespace App\Codification\Entity;

use App\Codification\OrigineSequence;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Séquence nationale du numéro d'ordre : une seule ligne (RG-13). La base refuse aussi de l'abaisser. */
#[ORM\Entity]
#[ORM\Table(name: 'sequence_matricule')]
class SequenceMatricule
{
    public const int ID = 1;
    /** Capacité nationale (RG-13 bis). */
    public const int MAXIMUM = 9999;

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

    /** Fixe le dernier numéro déjà attribué ; ne peut que relever la valeur. */
    public function initialiser(int $valeur, OrigineSequence $origine, string $motif, ?Utilisateur $auteur, \DateTimeImmutable $date): void
    {
        if ($valeur < $this->derniereValeur || $valeur > self::MAXIMUM) {
            throw new \InvalidArgumentException("Valeur de séquence refusée : $valeur.");
        }
        $this->derniereValeur = $valeur;
        $this->initialisee = true;
        $this->origine = $origine;
        $this->motif = $motif;
        $this->initialiseePar = $auteur;
        $this->initialiseeLe = $date;
    }

    /** Numéro suivant, une fois le matricule accepté (docs/06 §4). */
    public function attribuer(int $numero): void
    {
        if (!$this->initialisee || $numero !== $this->derniereValeur + 1 || $numero > self::MAXIMUM) {
            throw new \LogicException("Numéro d'ordre hors séquence : $numero.");
        }
        $this->derniereValeur = $numero;
    }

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
