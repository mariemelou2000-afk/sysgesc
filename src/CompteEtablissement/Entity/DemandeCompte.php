<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Entity;

use App\Commun\Langue\Langue;
use App\Commun\Saisie\Controle;
use App\CompteEtablissement\Dto\SaisieDemande;
use App\CompteEtablissement\Dto\SaisieIdentification;
use App\CompteEtablissement\StatutDemande;
use App\Etablissement\Entity\Etablissement;
use App\Fichier\FichierDepose;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\Mapping as ORM;

/** Demande de compte examinée par un agent (US-067, docs/14 §4). Le justificatif n'est pas une pièce de l'établissement : personne ne l'a encore vérifié. */
#[ORM\Entity]
#[ORM\Table(name: 'demande_compte_etablissement')]
#[ORM\Index(fields: ['statut', 'creeLe'])]
class DemandeCompte
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20)]
    private StatutDemande $statut = StatutDemande::EnAttente;

    #[ORM\Column(length: 60)]
    private string $matriculeSaisi;

    #[ORM\Column(length: 200)]
    private string $nomSaisi;

    #[ORM\Column(length: 200)]
    private string $chefSaisi;

    #[ORM\Column(length: 150)]
    private string $referenceOuvertureSaisie;

    #[ORM\Column(length: 100)]
    private string $demandeurNom;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $demandeurPrenom;

    #[ORM\Column(length: 180)]
    private string $demandeurEmail;

    #[ORM\Column(length: 30)]
    private string $demandeurTelephone;

    #[ORM\Column(length: 2)]
    private Langue $langue;

    #[ORM\Column(length: 255)]
    private string $fichier;

    #[ORM\Column(length: 255)]
    private string $nomOriginal;

    #[ORM\Column]
    private int $taille;

    #[ORM\Column(length: 100)]
    private string $mime;

    #[ORM\Column(length: 64)]
    private string $empreinte;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'traite_par_id')]
    private ?Utilisateur $traitePar = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $traiteLe = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $motif = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $justificatifEffaceLe = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Etablissement $etablissement,
        SaisieDemande $saisie,
        FichierDepose $depose,
        #[ORM\Column(length: 45, nullable: true)]
        private ?string $ip,
        #[ORM\Column]
        private \DateTimeImmutable $creeLe,
    ) {
        [$this->matriculeSaisi, $this->nomSaisi, $this->chefSaisi, $this->referenceOuvertureSaisie] = array_map(
            static fn (string $saisi): string => (string) Controle::texte($saisi), [$saisie->matricule, $saisie->nom, $saisie->chef, $saisie->reference],
        );
        $this->demandeurNom = (string) Controle::texte($saisie->demandeurNom);
        $this->demandeurPrenom = Controle::texte($saisie->demandeurPrenom);
        $this->demandeurEmail = Utilisateur::normaliserEmail($saisie->email);
        $this->demandeurTelephone = (string) Controle::texte($saisie->telephone);
        $this->langue = $saisie->langue;
        $this->fichier = $depose->chemin;
        $this->nomOriginal = $depose->nom;
        $this->taille = $depose->taille;
        $this->mime = $depose->mime;
        $this->empreinte = $depose->empreinte;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEtablissement(): Etablissement
    {
        return $this->etablissement;
    }

    public function getStatut(): StatutDemande
    {
        return $this->statut;
    }

    public function saisie(): SaisieIdentification
    {
        return new SaisieIdentification($this->matriculeSaisi, $this->nomSaisi, $this->chefSaisi, $this->referenceOuvertureSaisie);
    }

    /** @return array{string, string|null, string|null} nom, prénom, téléphone */
    public function identite(): array
    {
        return [$this->demandeurNom, $this->demandeurPrenom, $this->demandeurTelephone];
    }

    public function getDemandeurEmail(): string
    {
        return $this->demandeurEmail;
    }

    public function getLangue(): Langue
    {
        return $this->langue;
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

    public function getTraitePar(): ?Utilisateur
    {
        return $this->traitePar;
    }

    public function getTraiteLe(): ?\DateTimeImmutable
    {
        return $this->traiteLe;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    public function getIp(): ?string
    {
        return $this->ip;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function justificatifEfface(): bool
    {
        return null !== $this->justificatifEffaceLe;
    }

    public function effacerJustificatif(\DateTimeImmutable $date): void
    {
        $this->justificatifEffaceLe = $date;
    }

    /** @param Utilisateur|null $agent absent quand la demande expire */
    public function traiter(StatutDemande $statut, \DateTimeImmutable $date, ?Utilisateur $agent = null, ?string $motif = null): void
    {
        if (StatutDemande::EnAttente !== $this->statut || StatutDemande::EnAttente === $statut) {
            throw new \LogicException('Une demande ne se traite qu\'une fois.');
        }
        [$this->statut, $this->traiteLe, $this->traitePar, $this->motif] = [$statut, $date, $agent, $motif];
    }
}
