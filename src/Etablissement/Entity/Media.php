<?php

declare(strict_types=1);

namespace App\Etablissement\Entity;

use App\Etablissement\StatutMedia;
use App\Fichier\FichierDepose;
use App\Referentiel\Entity\CategorieMedia;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\Mapping as ORM;

/** Logo, couverture ou photo de la galerie (docs/04 §4) ; diffusable une fois validé (RG-34). */
#[ORM\Entity]
#[ORM\Table(name: 'media')]
#[ORM\Index(fields: ['etablissement', 'statut'])]
class Media
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Relatif au dossier de stockage. */
    #[ORM\Column(length: 255)]
    private string $fichier;

    #[ORM\Column(length: 255)]
    private string $miniature;

    #[ORM\Column]
    private int $taille;

    #[ORM\Column(length: 100)]
    private string $mime;

    #[ORM\Column(length: 10)]
    private StatutMedia $statut = StatutMedia::EnAttente;

    /** Qui a validé ou rejeté. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'valide_par_id')]
    private ?Utilisateur $validePar = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $valideLe = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $motifRejet = null;

    /** Faux quand une validation reste à annoncer à qui a envoyé la photo. */
    #[ORM\Column]
    private bool $auteurPrevenu = false;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Etablissement $etablissement,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private CategorieMedia $categorieMedia,
        FichierDepose $photo,
        FichierDepose $miniature,
        #[ORM\Column(length: 200, nullable: true)]
        public ?string $legende,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'cree_par_id', nullable: false)]
        private Utilisateur $creePar,
        #[ORM\Column]
        private \DateTimeImmutable $creeLe,
    ) {
        $this->fichier = $photo->chemin;
        $this->taille = $photo->taille;
        $this->mime = $photo->mime;
        $this->miniature = $miniature->chemin;
    }

    /** @param string|null $motif rejet s'il est donné, validation sinon */
    public function traiter(?string $motif, Utilisateur $auteur, \DateTimeImmutable $maintenant): void
    {
        if (StatutMedia::EnAttente !== $this->statut) {
            throw new \LogicException('Cette photo a déjà été examinée.');
        }
        $this->statut = null === $motif ? StatutMedia::Valide : StatutMedia::Rejete;
        $this->motifRejet = $motif;
        $this->validePar = $auteur;
        $this->valideLe = $maintenant;
        // Un rejet s'annonce tout de suite ; valider sa propre photo ne s'annonce pas.
        $this->auteurPrevenu = null !== $motif || $auteur === $this->creePar;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEtablissement(): Etablissement
    {
        return $this->etablissement;
    }

    public function getCategorieMedia(): CategorieMedia
    {
        return $this->categorieMedia;
    }

    public function getFichier(): string
    {
        return $this->fichier;
    }

    public function getMiniature(): string
    {
        return $this->miniature;
    }

    public function getTaille(): int
    {
        return $this->taille;
    }

    public function getMime(): string
    {
        return $this->mime;
    }

    public function getStatut(): StatutMedia
    {
        return $this->statut;
    }

    public function getValidePar(): ?Utilisateur
    {
        return $this->validePar;
    }

    public function getValideLe(): ?\DateTimeImmutable
    {
        return $this->valideLe;
    }

    public function getMotifRejet(): ?string
    {
        return $this->motifRejet;
    }

    public function estAuteurPrevenu(): bool
    {
        return $this->auteurPrevenu;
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
