<?php

declare(strict_types=1);

namespace App\Etablissement\Entity;

use App\Fichier\FichierDepose;
use App\Referentiel\Entity\TypePiece;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\Mapping as ORM;

/** Document d'un établissement (docs/04, US-037). Rattaché par clé étrangère (docs/12, 27/12/2026). */
#[ORM\Entity]
#[ORM\Table(name: 'piece_jointe')]
class PieceJointe
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $fichier;

    #[ORM\Column(length: 255)]
    private string $nomOriginal;

    #[ORM\Column]
    private int $taille;

    #[ORM\Column(length: 100)]
    private string $mime;

    /** SHA-256 du fichier conservé. */
    #[ORM\Column(length: 64)]
    private string $empreinte;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'cree_par_id', nullable: false)]
    private Utilisateur $creePar;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Etablissement $etablissement,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private TypePiece $typePiece,
        FichierDepose $depose,
        Utilisateur $auteur,
        \DateTimeImmutable $maintenant,
    ) {
        $this->remplacer($depose, $auteur, $maintenant);
    }

    /** L'ancien fichier reste dans le stockage ; le journal d'audit garde son emplacement et son empreinte. */
    public function remplacer(FichierDepose $depose, Utilisateur $auteur, \DateTimeImmutable $maintenant): void
    {
        $this->fichier = $depose->chemin;
        $this->nomOriginal = $depose->nom;
        $this->taille = $depose->taille;
        $this->mime = $depose->mime;
        $this->empreinte = $depose->empreinte;
        $this->creePar = $auteur;
        $this->creeLe = $maintenant;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEtablissement(): Etablissement
    {
        return $this->etablissement;
    }

    public function getTypePiece(): TypePiece
    {
        return $this->typePiece;
    }

    public function getFichier(): string
    {
        return $this->fichier;
    }

    public function getNomOriginal(): string
    {
        return $this->nomOriginal;
    }

    public function getTaille(): int
    {
        return $this->taille;
    }

    public function getMime(): string
    {
        return $this->mime;
    }

    public function getEmpreinte(): string
    {
        return $this->empreinte;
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
