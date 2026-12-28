<?php

declare(strict_types=1);

namespace App\Attestation\Entity;

use App\Fichier\FichierDepose;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Un fichier Word généré : jamais modifié ni supprimé (docs/12, 27/12/2026). */
#[ORM\Entity]
#[ORM\Table(name: 'attestation_version')]
#[ORM\UniqueConstraint(name: 'uniq_attestation_version', fields: ['attestation', 'numero'])]
class AttestationVersion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $fichierDocx;

    #[ORM\Column(length: 255)]
    private string $nom;

    #[ORM\Column(length: 64)]
    private string $empreinte;

    /** Ce qui a été imprimé. */
    #[ORM\Column(length: 150)]
    private string $numeroAttestation;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateAttestation;

    /** @param array<string, string> $donnees */
    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'versions')]
        #[ORM\JoinColumn(nullable: false)]
        private Attestation $attestation,
        #[ORM\Column]
        private int $numero,
        /** Matricule imprimé : une correction exceptionnelle peut l'avoir changé depuis. */
        #[ORM\Column(length: 20)]
        private string $matricule,
        /** Données imprimées de l'établissement (Balises::donnees), à comparer avec le répertoire. */
        #[ORM\Column(type: Types::JSON)]
        private array $donnees,
        FichierDepose $depose,
        /** Vide : gabarit provisoire. */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'gabarit_id')]
        private ?GabaritAttestation $gabarit,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'genere_par_id', nullable: false)]
        private Utilisateur $generePar,
        #[ORM\Column]
        private \DateTimeImmutable $genereLe,
    ) {
        $this->fichierDocx = $depose->chemin;
        $this->nom = $depose->nom;
        $this->empreinte = $depose->empreinte;
        $this->numeroAttestation = $attestation->getNumeroAttestation();
        $this->dateAttestation = $attestation->getDateAttestation();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAttestation(): Attestation
    {
        return $this->attestation;
    }

    public function getNumero(): int
    {
        return $this->numero;
    }

    public function getMatricule(): string
    {
        return $this->matricule;
    }

    /** @return array<string, string> */
    public function getDonnees(): array
    {
        return $this->donnees;
    }

    public function getFichierDocx(): string
    {
        return $this->fichierDocx;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function getEmpreinte(): string
    {
        return $this->empreinte;
    }

    public function getNumeroAttestation(): string
    {
        return $this->numeroAttestation;
    }

    public function getDateAttestation(): ?\DateTimeImmutable
    {
        return $this->dateAttestation;
    }

    public function getGabarit(): ?GabaritAttestation
    {
        return $this->gabarit;
    }

    public function getGenerePar(): Utilisateur
    {
        return $this->generePar;
    }

    public function getGenereLe(): \DateTimeImmutable
    {
        return $this->genereLe;
    }
}
