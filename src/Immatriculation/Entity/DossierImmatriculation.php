<?php

declare(strict_types=1);

namespace App\Immatriculation\Entity;

use App\Etablissement\Entity\Etablissement;
use App\Etablissement\StatutDossier;
use App\Immatriculation\SourceDossier;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Dossier d'immatriculation (docs/07). Son statut fait foi ; celui de la fiche le recopie (RG-84). */
#[ORM\Entity]
#[ORM\Table(name: 'dossier_immatriculation')]
class DossierImmatriculation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20)]
    private StatutDossier $statut = StatutDossier::Brouillon;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'soumis_par_id')]
    private ?Utilisateur $soumisPar = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $soumisLe = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'valide_par_id')]
    private ?Utilisateur $validePar = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $valideLe = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $motifRejet = null;

    /** Motif de la mise en attente, ou commentaire du validateur qui renvoie le dossier. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $commentaireInterne = null;

    /** Corrigée par le validateur ; vide : année de l'arrêté d'ouverture (docs/06 §2). */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public ?int $anneeOuvertureProposee = null;

    public function __construct(
        /** Un seul dossier par établissement au module 1 (docs/12, 27/12/2026). */
        #[ORM\ManyToOne(inversedBy: 'dossiers')]
        #[ORM\JoinColumn(nullable: false, unique: true)]
        private Etablissement $etablissement,
        #[ORM\Column(length: 10)]
        private SourceDossier $source = SourceDossier::Saisie,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEtablissement(): Etablissement
    {
        return $this->etablissement;
    }

    public function getSource(): SourceDossier
    {
        return $this->source;
    }

    public function getStatut(): StatutDossier
    {
        return $this->statut;
    }

    /** Réservé au workflow « dossier » et à Etablissement::importer() : la fiche change avec le dossier, dans la même écriture. */
    public function setStatut(StatutDossier $statut): void
    {
        $this->statut = $statut;
        $this->etablissement->refleter($this);
    }

    public function noterSoumission(Utilisateur $auteur, \DateTimeImmutable $date): void
    {
        $this->soumisPar = $auteur;
        $this->soumisLe = $date;
    }

    public function noterValidation(Utilisateur $auteur, \DateTimeImmutable $date): void
    {
        $this->validePar = $auteur;
        $this->valideLe = $date;
    }

    public function getSoumisPar(): ?Utilisateur
    {
        return $this->soumisPar;
    }

    public function getSoumisLe(): ?\DateTimeImmutable
    {
        return $this->soumisLe;
    }

    public function getValidePar(): ?Utilisateur
    {
        return $this->validePar;
    }

    public function getValideLe(): ?\DateTimeImmutable
    {
        return $this->valideLe;
    }
}
