<?php

declare(strict_types=1);

namespace App\Etablissement\Entity;

use App\Acces\CibleProtegee;
use App\Codification\Entity\CodificationVersion;
use App\Codification\MatriculeCompose;
use App\Codification\MatriculeDecode;
use App\Etablissement\StatutDossier;
use App\Immatriculation\Entity\DossierImmatriculation;
use App\Immatriculation\SourceDossier;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\ModeFonctionnement;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\RaisonNonFonctionnel;
use App\Referentiel\Entity\Regime;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\Zone;
use App\Referentiel\Secteur;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Fiche d'un établissement (docs/04 §4). Les champs publics sont de simples données, contrôlées par
 * les services de saisie ; ce qui porte une règle ne change que par une méthode.
 * Un champ exigé par RG-01 peut rester vide jusqu'à la soumission (docs/12, 27/12/2026).
 */
#[ORM\Entity]
#[ORM\Table(name: 'etablissement')]
#[ORM\Index(fields: ['directionCourante', 'ordre', 'branche'])]
#[ORM\Index(fields: ['statutDossier'])]
#[ORM\Index(fields: ['nom'])]
#[ORM\Index(fields: ['latitudeCourante'])]
#[ORM\Index(fields: ['longitudeCourante'])]
class Etablissement implements CibleProtegee
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    private ?Branche $branche = null;

    /** @var Collection<int, NatureTechnique> */
    #[ORM\ManyToMany(targetEntity: NatureTechnique::class)]
    #[ORM\JoinTable(name: 'etablissement_nature')]
    #[ORM\JoinColumn(name: 'etablissement_id')]
    #[ORM\InverseJoinColumn(name: 'nature_technique_id', onDelete: 'RESTRICT')]
    private Collection $natures;

    /** Origine, jamais modifiée : elle garde la lecture après un transfert (docs/03 §4). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Direction $directionCreation;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Direction $directionCourante;

    #[ORM\ManyToOne]
    public ?SousSysteme $sousSysteme = null;

    #[ORM\ManyToOne]
    public ?Cycle $cycle = null;

    #[ORM\ManyToOne]
    public ?ModeFonctionnement $modeFonctionnement = null;

    #[ORM\ManyToOne]
    public ?Regime $regime = null;

    /** Département et région s'en déduisent (RG-30). */
    #[ORM\ManyToOne]
    public ?Arrondissement $arrondissement = null;

    #[ORM\ManyToOne]
    public ?Zone $zone = null;

    #[ORM\Column(length: 150, nullable: true)]
    public ?string $ville = null;

    /** Chefferie de 3e degré ou quartier (RG-31). */
    #[ORM\Column(length: 150, nullable: true)]
    public ?string $chefferie = null;

    #[ORM\Column(length: 500, nullable: true)]
    public ?string $adresse = null;

    #[ORM\Column(length: 30, nullable: true)]
    public ?string $telephone = null;

    #[ORM\Column(length: 180, nullable: true)]
    public ?string $email = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $siteWeb = null;

    /** Facultative, jamais exigée ; ce n'est pas une donnée personnelle. */
    #[ORM\Column(length: 255, nullable: true)]
    public ?string $devise = null;

    /** Référence du titre ; renseignée, elle vaut « titre foncier présent ». */
    #[ORM\Column(length: 255, nullable: true)]
    public ?string $titrePropriete = null;

    #[ORM\Column(name: 'superficie_m2', nullable: true)]
    public ?int $superficieM2 = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private StatutEtablissement $statut;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $statutDepuis;

    #[ORM\ManyToOne]
    private ?RaisonNonFonctionnel $raisonNonFonctionnel = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $raisonAutre = null;

    /**
     * Copie de la dernière position validée (docs/04 §4) ; l'historique est dans PositionGps.
     *
     * @var numeric-string|null
     */
    #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 6, nullable: true)]
    private ?string $latitudeCourante = null;

    /** @var numeric-string|null */
    #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 6, nullable: true)]
    private ?string $longitudeCourante = null;

    /** Vide jusqu'à la génération (US-041) ou l'import (US-053). */
    #[ORM\Column(length: 20, unique: true, nullable: true)]
    private ?string $matricule = null;

    #[ORM\Column(type: Types::SMALLINT, unique: true, nullable: true)]
    private ?int $numeroOrdre = null;

    /** Année codée dans le matricule. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $anneeOuvertureMatricule = null;

    /**
     * Codes et libellés au moment de la génération (docs/06 §4).
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $matriculeInstantane = null;

    #[ORM\ManyToOne]
    private ?CodificationVersion $codificationVersion = null;

    /** Matricule hérité, repris tel quel (RG-12). */
    #[ORM\Column(options: ['default' => false])]
    private bool $matriculeImporte = false;

    /** Tous ses blocs sont reconnus (docs/06 §6). Vide sans matricule. */
    #[ORM\Column(nullable: true)]
    private ?bool $matriculeConforme = null;

    /** « RN n° … du … » de l'attestation ; égal au numéro d'ordre (RG-15) [À CONFIRMER]. */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $numeroRn = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateRn = null;

    /** Miroir en lecture seule de dossier_immatriculation.statut (RG-84) : voir refleter(). */
    #[ORM\Column(length: 20)]
    private StatutDossier $statutDossier = StatutDossier::Brouillon;

    /**
     * Un seul au module 1. Une collection n'est lue qu'au besoin, donc jamais pour une liste.
     *
     * @var Collection<int, DossierImmatriculation>
     */
    #[ORM\OneToMany(targetEntity: DossierImmatriculation::class, mappedBy: 'etablissement', cascade: ['persist', 'refresh'])]
    private Collection $dossiers;

    /** Fiche créée par erreur : SansFichesSupprimees l'écarte de toutes les lectures. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $supprimeLe = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'modifie_par_id')]
    private ?Utilisateur $modifiePar = null;

    #[ORM\Column]
    private \DateTimeImmutable $modifieLe;

    /** @param list<NatureTechnique> $natures */
    public function __construct(
        #[ORM\Column(length: 255)]
        private string $nom,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private TypeEnseignement $typeEnseignement,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Ordre $ordre,
        ?Branche $branche,
        array $natures,
        StatutEtablissement $statut,
        \DateTimeImmutable $statutDepuis,
        /** Vide : créé hors de l'écran (import). */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'cree_par_id')]
        private ?Utilisateur $creePar,
        #[ORM\Column]
        private \DateTimeImmutable $creeLe,
    ) {
        $this->natures = new ArrayCollection();
        $this->dossiers = new ArrayCollection([new DossierImmatriculation($this)]);
        $this->directionCreation = $this->directionCourante = $typeEnseignement->direction;
        $this->statut = $statut;
        $this->statutDepuis = $statutDepuis;
        $this->modifieLe = $creeLe;
        $this->definirIdentite($nom, $typeEnseignement, $ordre, $branche, $natures);
    }

    /**
     * Établissement déjà immatriculé (docs/08 §4) : son dossier naît validé, sans passer par le circuit de validation.
     *
     * @param list<NatureTechnique> $natures
     * @param Direction|null        $origine    direction d'origine d'un polyvalent ; vide : celle du type
     * @param array<string, mixed>  $instantane
     */
    public static function importer(
        string $nom, TypeEnseignement $type, Ordre $ordre, ?Branche $branche, array $natures, StatutEtablissement $statut, \DateTimeImmutable $statutDepuis,
        ?Direction $origine, MatriculeDecode $matricule, array $instantane, ?int $numero, Utilisateur $auteur, \DateTimeImmutable $date,
    ): self {
        $e = new self($nom, $type, $ordre, $branche, $natures, $statut, $statutDepuis, $auteur, $date);
        $e->directionCreation = $origine ?? $e->directionCreation;
        $e->dossiers = new ArrayCollection([$dossier = new DossierImmatriculation($e, SourceDossier::Import)]);
        $dossier->setStatut(StatutDossier::Valide);
        $e->reprendreMatricule($matricule, $instantane, $numero);

        return $e;
    }

    /**
     * Le type reste dans la direction courante : en changer est un transfert (RG-45, jalon 8).
     *
     * @param list<NatureTechnique> $natures
     */
    public function definirIdentite(string $nom, TypeEnseignement $type, Ordre $ordre, ?Branche $branche, array $natures): void
    {
        if ($type->direction !== $this->directionCourante) {
            throw new \LogicException("Le type d'enseignement relève d'une autre direction.");
        }
        $this->nom = $nom;
        $this->typeEnseignement = $type;
        $this->ordre = $ordre;
        $this->branche = $branche;
        foreach ($this->getNatures() as $ancienne) {
            if (!\in_array($ancienne, $natures, true)) {
                $this->natures->removeElement($ancienne);
            }
        }
        foreach ($natures as $nature) {
            if (!$this->natures->contains($nature)) {
                $this->natures->add($nature);
            }
        }
    }

    /** Extension (RG-43) : une nature s'ajoute, aucune ne se retire. */
    public function ajouterNatures(NatureTechnique ...$natures): void
    {
        foreach ($natures as $nature) {
            if (!$this->natures->contains($nature)) {
                $this->natures->add($nature);
            }
        }
    }

    /** Réservé à PassagesPolyvalents (RG-45) : la direction de création garde la lecture, le matricule ne change pas. */
    public function passerAuPolyvalent(TypeEnseignement $polyvalent, NatureTechnique ...$natures): void
    {
        $this->typeEnseignement = $polyvalent;
        $this->directionCourante = $polyvalent->direction;
        $this->ajouterNatures(...$natures);
    }

    public function changerStatut(StatutEtablissement $statut, \DateTimeImmutable $depuis, ?RaisonNonFonctionnel $raison = null, ?string $raisonAutre = null): void
    {
        $this->statut = $statut;
        $this->statutDepuis = $depuis;
        $this->raisonNonFonctionnel = $raison;
        $this->raisonAutre = $raisonAutre;
    }

    /**
     * Réservé à PositionGps::valider().
     *
     * @param numeric-string $latitude
     * @param numeric-string $longitude
     */
    public function placer(string $latitude, string $longitude): void
    {
        $this->latitudeCourante = $latitude;
        $this->longitudeCourante = $longitude;
    }

    /** Avec six décimales, comme en base. */
    public function estPlaceEn(string $latitude, string $longitude): bool
    {
        return $this->latitudeCourante === $latitude && $this->longitudeCourante === $longitude;
    }

    /** @return array{latitude: float, longitude: float}|null */
    public function getPosition(): ?array
    {
        return null === $this->latitudeCourante ? null : ['latitude' => (float) $this->latitudeCourante, 'longitude' => (float) $this->longitudeCourante];
    }

    public function marquerModifie(Utilisateur $auteur, \DateTimeImmutable $date): void
    {
        $this->modifiePar = $auteur;
        $this->modifieLe = $date;
    }

    /** Réservé à GenerationMatricule, une seule fois (RG-10). */
    public function immatriculer(MatriculeCompose $compose, \DateTimeImmutable $date): void
    {
        if (null !== $this->matricule) {
            throw new \LogicException('Le matricule est immuable.');
        }
        $this->numeroOrdre = $compose->numero;
        $this->numeroRn = \sprintf('%04d', $compose->numero);
        $this->dateRn = $date;
        $this->matriculeConforme = true;
        $this->recopier($compose);
    }

    /**
     * Réservé à l'import : matricule existant, conservé tel quel même s'il n'est pas conforme.
     *
     * @param array<string, mixed> $instantane
     * @param int|null             $numero     vide aussi quand un autre établissement a déjà ce numéro (docs/12, 28/12/2026)
     */
    public function reprendreMatricule(MatriculeDecode $lu, array $instantane, ?int $numero): void
    {
        // Seul un matricule importé non conforme se relit, une fois ses codes corrigés ; la base le vérifie aussi.
        if (null !== $this->matricule && ($this->matricule !== $lu->matricule || !$this->matriculeImporte || true === $this->matriculeConforme || !$lu->estConforme())) {
            throw new \LogicException('Le matricule est immuable.');
        }
        $this->matricule = $lu->matricule;
        $this->matriculeImporte = true;
        $this->matriculeConforme = $lu->estConforme();
        $this->matriculeInstantane = $instantane;
        if ($lu->estConforme()) {
            $this->numeroOrdre = $numero;
            $this->anneeOuvertureMatricule = $lu->annee;
        }
    }

    /** Avant la première attestation seulement (RG-15). */
    public function corrigerRn(?string $numero, ?\DateTimeImmutable $date): void
    {
        $this->numeroRn = $numero;
        $this->dateRn = $date;
    }

    /** Réservé à Corrections, après la ligne d'historique : sans elle, la base refuse (US-042). */
    public function corrigerMatricule(MatriculeCompose $compose): void
    {
        if (null === $this->matricule || $compose->numero !== $this->numeroOrdre) {
            throw new \LogicException("Une correction garde le numéro d'ordre.");
        }
        $this->recopier($compose);
    }

    /**
     * Réservé à CorrectionsImport, après la ligne d'historique : le document porte un autre matricule que le fichier importé.
     *
     * @param array<string, mixed> $instantane
     */
    public function remplacerMatriculeImporte(MatriculeDecode $lu, array $instantane, ?int $numero): void
    {
        if (!$this->matriculeImporte) {
            throw new \LogicException('Un matricule généré ne se ressaisit pas.');
        }
        $this->matricule = $lu->matricule;
        $this->matriculeConforme = $lu->estConforme();
        $this->matriculeInstantane = $instantane;
        $this->numeroOrdre = $lu->estConforme() ? $numero : null;
        $this->anneeOuvertureMatricule = $lu->estConforme() ? $lu->annee : null;
    }

    private function recopier(MatriculeCompose $compose): void
    {
        $this->matricule = $compose->matricule;
        $this->anneeOuvertureMatricule = $compose->annee;
        $this->matriculeInstantane = $compose->instantane;
        $this->codificationVersion = $compose->version;
    }

    /** Un matricule est définitif, et sa fiche avec lui ; la base le garantit aussi. */
    public function estSupprimable(): bool
    {
        return null === $this->matricule && null === $this->numeroOrdre;
    }

    public function supprimer(Utilisateur $auteur, \DateTimeImmutable $date): void
    {
        if (!$this->estSupprimable()) {
            throw new \LogicException('Un établissement immatriculé ne se supprime pas.');
        }
        $this->supprimeLe = $date;
        $this->marquerModifie($auteur, $date);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function getTypeEnseignement(): TypeEnseignement
    {
        return $this->typeEnseignement;
    }

    public function getOrdre(): Ordre
    {
        return $this->ordre;
    }

    public function getSecteur(): Secteur
    {
        return $this->ordre->secteur;
    }

    /** Un établissement public est créé par l'État : ni fondateur, ni demande d'immatriculation (RG-35). */
    public function aUnFondateur(): bool
    {
        return Secteur::Prive === $this->getSecteur();
    }

    public function getBranche(): ?Branche
    {
        return $this->branche;
    }

    /** @return list<NatureTechnique> */
    public function getNatures(): array
    {
        return array_values($this->natures->toArray());
    }

    public function getDirectionCreation(): Direction
    {
        return $this->directionCreation;
    }

    public function getDirectionCourante(): Direction
    {
        return $this->directionCourante;
    }

    public function getStatut(): StatutEtablissement
    {
        return $this->statut;
    }

    public function getStatutDepuis(): \DateTimeImmutable
    {
        return $this->statutDepuis;
    }

    public function getRaisonNonFonctionnel(): ?RaisonNonFonctionnel
    {
        return $this->raisonNonFonctionnel;
    }

    public function getRaisonAutre(): ?string
    {
        return $this->raisonAutre;
    }

    public function getMatricule(): ?string
    {
        return $this->matricule;
    }

    public function getNumeroOrdre(): ?int
    {
        return $this->numeroOrdre;
    }

    public function getAnneeOuvertureMatricule(): ?int
    {
        return $this->anneeOuvertureMatricule;
    }

    /** @return array<string, mixed>|null */
    public function getMatriculeInstantane(): ?array
    {
        return $this->matriculeInstantane;
    }

    public function getCodificationVersion(): ?CodificationVersion
    {
        return $this->codificationVersion;
    }

    public function estMatriculeImporte(): bool
    {
        return $this->matriculeImporte;
    }

    public function estMatriculeConforme(): ?bool
    {
        return $this->matriculeConforme;
    }

    public function getNumeroRn(): ?string
    {
        return $this->numeroRn;
    }

    public function getDateRn(): ?\DateTimeImmutable
    {
        return $this->dateRn;
    }

    public function getStatutDossier(): StatutDossier
    {
        return $this->statutDossier;
    }

    public function getDossier(): DossierImmatriculation
    {
        return $this->dossiers->first() ?: throw new \LogicException('Établissement sans dossier.');
    }

    /** Réservé à DossierImmatriculation::setStatut(). */
    public function refleter(DossierImmatriculation $dossier): void
    {
        $this->statutDossier = $dossier->getStatut();
    }

    /** Relue par un validateur, ou rejetée : rien ne change avant un renvoi ou une réouverture (docs/12, 27/12/2026). */
    public function estVerrouille(): bool
    {
        return \in_array($this->statutDossier, [StatutDossier::AValider, StatutDossier::Rejete], true);
    }

    public function getCreePar(): ?Utilisateur
    {
        return $this->creePar;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getModifiePar(): ?Utilisateur
    {
        return $this->modifiePar;
    }

    public function getModifieLe(): \DateTimeImmutable
    {
        return $this->modifieLe;
    }
}
