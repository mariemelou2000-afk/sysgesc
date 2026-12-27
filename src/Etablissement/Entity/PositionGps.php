<?php

declare(strict_types=1);

namespace App\Etablissement\Entity;

use App\Etablissement\SourcePosition;
use App\Etablissement\StatutPosition;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Position proposée pour un établissement (docs/04 §4). La courante est la dernière validée. */
#[ORM\Entity]
#[ORM\Table(name: 'position_gps')]
class PositionGps
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 10)]
    private StatutPosition $statut = StatutPosition::EnAttente;

    /** Qui a validé ou rejeté. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'valide_par_id')]
    private ?Utilisateur $validePar = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $valideLe = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $motifRejet = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Etablissement $etablissement,
        /** @var numeric-string */
        #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 6)]
        private string $latitude,
        /** @var numeric-string */
        #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 6)]
        private string $longitude,
        #[ORM\Column(length: 15)]
        private SourcePosition $source,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'propose_par_id', nullable: false)]
        private Utilisateur $proposePar,
        #[ORM\Column]
        private \DateTimeImmutable $proposeLe,
    ) {
    }

    public function valider(Utilisateur $auteur, \DateTimeImmutable $maintenant): void
    {
        $this->traiter(StatutPosition::Validee, $auteur, $maintenant);
        $this->etablissement->placer($this->latitude, $this->longitude);
    }

    public function rejeter(string $motif, Utilisateur $auteur, \DateTimeImmutable $maintenant): void
    {
        $this->traiter(StatutPosition::Rejetee, $auteur, $maintenant);
        $this->motifRejet = $motif;
    }

    private function traiter(StatutPosition $statut, Utilisateur $auteur, \DateTimeImmutable $maintenant): void
    {
        if (StatutPosition::EnAttente !== $this->statut) {
            throw new \LogicException('Cette position a déjà été traitée.');
        }
        $this->statut = $statut;
        $this->validePar = $auteur;
        $this->valideLe = $maintenant;
    }

    /**
     * @param numeric-string $latitude
     * @param numeric-string $longitude
     */
    public function estEn(string $latitude, string $longitude): bool
    {
        return $this->latitude === $latitude && $this->longitude === $longitude;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEtablissement(): Etablissement
    {
        return $this->etablissement;
    }

    public function getLatitude(): float
    {
        return (float) $this->latitude;
    }

    public function getLongitude(): float
    {
        return (float) $this->longitude;
    }

    public function getSource(): SourcePosition
    {
        return $this->source;
    }

    public function getStatut(): StatutPosition
    {
        return $this->statut;
    }

    public function getProposePar(): Utilisateur
    {
        return $this->proposePar;
    }

    public function getProposeLe(): \DateTimeImmutable
    {
        return $this->proposeLe;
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
}
