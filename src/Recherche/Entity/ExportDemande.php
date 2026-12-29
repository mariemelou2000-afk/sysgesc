<?php

declare(strict_types=1);

namespace App\Recherche\Entity;

use App\Audit\Attribut\NonAudite;
use App\Commun\Langue\Langue;
use App\Recherche\Export\FormatExport;
use App\Recherche\Export\StatutExport;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Fichier demandé depuis le répertoire (US-098). Le journal d'audit reçoit une entrée « EXPORT », plus parlante. */
#[NonAudite]
#[ORM\Entity]
#[ORM\Table(name: 'export_demande')]
#[ORM\Index(fields: ['expireLe'])]
class ExportDemande
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(nullable: true)]
    private ?int $nombreLignes = null;

    #[ORM\Column(length: 10)]
    private StatutExport $statut = StatutExport::EnCours;

    /** Relatif au dossier de stockage. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $fichier = null;

    /**
     * @param array<string, mixed> $filtres  la recherche, comme DemandeRecherche
     * @param list<string>         $colonnes
     * @param string               $droits   empreinte des droits de l'auteur : s'ils changent, le fichier ne s'ouvre plus
     */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Utilisateur $utilisateur,
        #[ORM\Column(length: 4)]
        private FormatExport $format,
        #[ORM\Column(type: Types::JSON)]
        private array $filtres,
        #[ORM\Column(type: Types::JSON)]
        private array $colonnes,
        #[ORM\Column(length: 2)]
        private Langue $langue,
        #[ORM\Column(length: 64)]
        private string $droits,
        #[ORM\Column]
        private \DateTimeImmutable $creeLe,
        #[ORM\Column]
        private \DateTimeImmutable $expireLe,
    ) {
    }

    public function terminer(string $fichier, int $nombreLignes, \DateTimeImmutable $expireLe): void
    {
        $this->statut = StatutExport::Pret;
        $this->fichier = $fichier;
        $this->nombreLignes = $nombreLignes;
        $this->expireLe = $expireLe;
    }

    /** @param \DateTimeImmutable|null $expireLe pour que l'échec reste visible de son auteur */
    public function echouer(?\DateTimeImmutable $expireLe = null): void
    {
        $this->expireLe = $expireLe ?? $this->expireLe;
        $this->statut = StatutExport::Erreur;
    }

    public function expirer(): void
    {
        $this->statut = StatutExport::Expire;
        $this->fichier = null;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUtilisateur(): Utilisateur
    {
        return $this->utilisateur;
    }

    public function getFormat(): FormatExport
    {
        return $this->format;
    }

    /** @return array<string, mixed> */
    public function getFiltres(): array
    {
        return $this->filtres;
    }

    /** @return list<string> */
    public function getColonnes(): array
    {
        return $this->colonnes;
    }

    public function getLangue(): Langue
    {
        return $this->langue;
    }

    public function getDroits(): string
    {
        return $this->droits;
    }

    public function getNombreLignes(): ?int
    {
        return $this->nombreLignes;
    }

    public function getStatut(): StatutExport
    {
        return $this->statut;
    }

    public function getFichier(): ?string
    {
        return $this->fichier;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getExpireLe(): \DateTimeImmutable
    {
        return $this->expireLe;
    }
}
