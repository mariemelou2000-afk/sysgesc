<?php

declare(strict_types=1);

namespace App\Attestation\Entity;

use App\Attestation\StatutAttestation;
use App\Audit\Attribut\DonneeSensible;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\PieceJointe;
use App\Fichier\FichierDepose;
use App\Referentiel\Entity\UniteOrganisationnelle;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Attestation d'immatriculation (docs/09). Son jeton, imprimé dans le QR code, ne change jamais. */
#[ORM\Entity]
#[ORM\Table(name: 'attestation')]
class Attestation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 10)]
    private StatutAttestation $statut = StatutAttestation::Generee;

    #[ORM\Column(length: 150)]
    private string $numeroAttestation = '';

    /** Vide : laissée à compléter à la main. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateAttestation = null;

    #[ORM\Column(length: 100)]
    private string $villeEmission = '';

    /** Unité qui figure dans l'en-tête. */
    #[ORM\ManyToOne]
    private ?UniteOrganisationnelle $unite = null;

    /** @var Collection<int, AttestationVersion> de la plus ancienne à la plus récente */
    #[ORM\OneToMany(targetEntity: AttestationVersion::class, mappedBy: 'attestation', cascade: ['persist'])]
    #[ORM\OrderBy(['numero' => 'ASC'])]
    private Collection $versions;

    /** Scan signé, de type ATTESTATION_SIGNEE. */
    #[ORM\ManyToOne]
    private ?PieceJointe $pieceSignee = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $remiseLe = null;

    #[ORM\Column(length: 200, nullable: true)]
    private ?string $remiseA = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $motifAnnulation = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'annulee_par_id')]
    private ?Utilisateur $annuleePar = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $annuleeLe = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Etablissement $etablissement,
        #[ORM\Column(length: 32, unique: true)]
        #[DonneeSensible]
        private string $jetonVerification,
    ) {
        $this->versions = new ArrayCollection();
    }

    /** Avant signature seulement (RG-80). */
    public function preparer(string $numero, ?\DateTimeImmutable $date, string $ville, ?UniteOrganisationnelle $unite): void
    {
        if (StatutAttestation::Generee !== $this->statut) {
            throw new \LogicException("Une attestation signée, remise ou annulée n'est plus modifiable.");
        }
        $this->numeroAttestation = $numero;
        $this->dateAttestation = $date;
        $this->villeEmission = $ville;
        $this->unite = $unite;
    }

    /** @param array<string, string> $donnees */
    public function ajouterVersion(FichierDepose $depose, array $donnees, ?GabaritAttestation $gabarit, Utilisateur $auteur, \DateTimeImmutable $maintenant): AttestationVersion
    {
        $version = new AttestationVersion($this, $this->versions->count() + 1, (string) $this->etablissement->getMatricule(), $donnees, $depose, $gabarit, $auteur, $maintenant);
        $this->versions->add($version);

        return $version;
    }

    /** Le scan peut arriver après la remise : l'attestation reste alors remise. */
    public function signer(PieceJointe $scan): void
    {
        $this->pieceSignee = $scan;
        if (StatutAttestation::Generee === $this->statut) {
            $this->statut = StatutAttestation::Signee;
        }
    }

    /** Possible sans scan, qui est facultatif (RG-81). Rappelée, elle corrige la date ou la personne. */
    public function remettre(?\DateTimeImmutable $date, ?string $personne): void
    {
        $this->statut = StatutAttestation::Remise;
        $this->remiseLe = $date;
        $this->remiseA = $personne;
    }

    public function annuler(string $motif, Utilisateur $auteur, \DateTimeImmutable $maintenant): void
    {
        $this->statut = StatutAttestation::Annulee;
        $this->motifAnnulation = $motif;
        $this->annuleePar = $auteur;
        $this->annuleeLe = $maintenant;
    }

    /** Vrai après une correction exceptionnelle : le document porte l'ancien matricule. */
    public function matriculeDepasse(): bool
    {
        $derniere = $this->versions->last();

        return false !== $derniere && $derniere->getMatricule() !== $this->etablissement->getMatricule();
    }

    /**
     * @param array<string, string> $actuelles données du répertoire aujourd'hui
     *
     * @return list<string> celles qui ne sont plus ce que porte le dernier document
     */
    public function donneesModifiees(array $actuelles): array
    {
        $derniere = $this->versions->last();

        return false === $derniere ? [] : array_keys(array_diff_assoc($actuelles, $derniere->getDonnees()));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEtablissement(): Etablissement
    {
        return $this->etablissement;
    }

    public function getJetonVerification(): string
    {
        return $this->jetonVerification;
    }

    public function getStatut(): StatutAttestation
    {
        return $this->statut;
    }

    public function getNumeroAttestation(): string
    {
        return $this->numeroAttestation;
    }

    public function getDateAttestation(): ?\DateTimeImmutable
    {
        return $this->dateAttestation;
    }

    public function getVilleEmission(): string
    {
        return $this->villeEmission;
    }

    public function getUnite(): ?UniteOrganisationnelle
    {
        return $this->unite;
    }

    /** @return list<AttestationVersion> */
    public function getVersions(): array
    {
        return array_values($this->versions->toArray());
    }

    public function getPieceSignee(): ?PieceJointe
    {
        return $this->pieceSignee;
    }

    public function getRemiseLe(): ?\DateTimeImmutable
    {
        return $this->remiseLe;
    }

    public function getRemiseA(): ?string
    {
        return $this->remiseA;
    }

    public function getMotifAnnulation(): ?string
    {
        return $this->motifAnnulation;
    }

    public function getAnnuleePar(): ?Utilisateur
    {
        return $this->annuleePar;
    }

    public function getAnnuleeLe(): ?\DateTimeImmutable
    {
        return $this->annuleeLe;
    }
}
