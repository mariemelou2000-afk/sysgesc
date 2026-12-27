<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use App\Commun\Langue\LibelleBilingue;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Gabarit R : colonnes communes à toutes les listes administrables (docs/04 §0). */
#[ORM\MappedSuperclass]
abstract class Referentiel implements LibelleBilingue
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Clé technique stable, distincte du libellé. */
    #[ORM\Column(length: 64, unique: true)]
    private string $code;

    #[ORM\Column]
    private string $libelleFr;

    #[ORM\Column(nullable: true)]
    private ?string $libelleEn;

    #[ORM\Column(options: ['default' => true])]
    private bool $actif = true;

    /** Ordre d'affichage. */
    #[ORM\Column(options: ['default' => 0])]
    private int $rang = 0;

    /** Livré avec la plateforme : code figé et suppression interdite. */
    #[ORM\Column(options: ['default' => false])]
    private bool $initial = false;

    /** Donnée douteuse à contrôler (transcription des scans). */
    #[ORM\Column(options: ['default' => false])]
    private bool $aVerifier = false;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    public function __construct(string $code, string $libelleFr, ?string $libelleEn = null)
    {
        $this->code = $code;
        $this->libelleFr = $libelleFr;
        $this->libelleEn = $libelleEn;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getLibelleFr(): string
    {
        return $this->libelleFr;
    }

    public function getLibelleEn(): ?string
    {
        return $this->libelleEn;
    }

    public function definirLibelles(string $fr, ?string $en): void
    {
        $this->libelleFr = $fr;
        $this->libelleEn = $en;
    }

    public function estActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): void
    {
        $this->actif = $actif;
    }

    public function getRang(): int
    {
        return $this->rang;
    }

    public function setRang(int $rang): void
    {
        $this->rang = $rang;
    }

    public function estInitial(): bool
    {
        return $this->initial;
    }

    public function marquerInitial(): void
    {
        $this->initial = true;
    }

    public function estAVerifier(): bool
    {
        return $this->aVerifier;
    }

    public function setAVerifier(bool $aVerifier): void
    {
        $this->aVerifier = $aVerifier;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $this->note = $note;
    }
}
