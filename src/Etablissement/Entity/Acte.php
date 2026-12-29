<?php

declare(strict_types=1);

namespace App\Etablissement\Entity;

use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\TypeActe;
use App\Referentiel\Entity\TypeExtension;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Arrêté de création, d'ouverture ou d'extension (docs/04 §4, RG-04). */
#[ORM\Entity]
#[ORM\Table(name: 'acte')]
#[ORM\UniqueConstraint(name: 'uniq_acte_unique', fields: ['etablissement', 'unicite'])]
class Acte
{
    /** Types livrés : leur code est figé. */
    public const string CREATION = 'CREATION';
    public const string OUVERTURE = 'OUVERTURE';
    public const string EXTENSION = 'EXTENSION';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Code du type s'il ne peut exister qu'une fois par établissement, vide pour une extension :
     * la base refuse ainsi un second acte de création ou d'ouverture, même enregistré au même instant.
     */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $unicite;

    #[ORM\Column(length: 150)]
    private string $reference;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateActe;

    #[ORM\Column(length: 1000, nullable: true)]
    private ?string $objet;

    #[ORM\ManyToOne]
    private ?PieceJointe $pieceJointe;

    /** Ce que l'extension donne à l'établissement, selon l'effet de son type ; facultatif jusqu'à l'application. */
    #[ORM\ManyToOne]
    private ?Cycle $cycle = null;

    #[ORM\ManyToOne]
    private ?SousSysteme $sousSysteme = null;

    /** @var Collection<int, NatureTechnique> natures ajoutées */
    #[ORM\ManyToMany(targetEntity: NatureTechnique::class)]
    #[ORM\JoinTable(name: 'acte_nature')]
    #[ORM\JoinColumn(name: 'acte_id')]
    #[ORM\InverseJoinColumn(name: 'nature_technique_id', onDelete: 'RESTRICT')]
    private Collection $natures;

    /** Dernière personne à en avoir changé le contenu ; vide : avant le jalon 8, ou import. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'saisi_par_id')]
    private ?Utilisateur $saisiPar = null;

    /** Effets de l'extension déclenchés (US-070). */
    #[ORM\Column(options: ['default' => false])]
    private bool $applique = false;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'applique_par_id')]
    private ?Utilisateur $appliquePar = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $appliqueLe = null;

    /**
     * Établissement avant et après l'application : voir EtatEtablissement.
     *
     * @var array<string, list<array{code: string, libelle_fr: string, libelle_en: string|null}>>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $etatAvant = null;

    /** @var array<string, list<array{code: string, libelle_fr: string, libelle_en: string|null}>>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $etatApres = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Etablissement $etablissement,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private TypeActe $typeActe,
        /** Renseigné pour une extension, et seulement là. */
        #[ORM\ManyToOne]
        private ?TypeExtension $typeExtension,
        /** Direction qui a saisi l'acte. */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'direction_saisie_id', nullable: false)]
        private Direction $directionSaisie,
        string $reference,
        \DateTimeImmutable $dateActe,
        ?string $objet,
        ?PieceJointe $pieceJointe,
    ) {
        $this->natures = new ArrayCollection();
        $this->unicite = self::EXTENSION === $typeActe->getCode() ? null : $typeActe->getCode();
        $this->modifier($typeExtension, $reference, $dateActe, $objet, $pieceJointe);
    }

    public function modifier(?TypeExtension $typeExtension, string $reference, \DateTimeImmutable $dateActe, ?string $objet, ?PieceJointe $pieceJointe): void
    {
        if ($this->applique) {
            throw new \LogicException("Un acte appliqué n'est plus modifiable.");
        }
        if ((null === $this->unicite) !== (null !== $typeExtension)) {
            throw new \LogicException("Le type d'extension va avec une extension, et seulement avec elle.");
        }
        $this->typeExtension = $typeExtension;
        $this->reference = $reference;
        $this->dateActe = $dateActe;
        $this->objet = $objet;
        $this->pieceJointe = $pieceJointe;
    }

    /** @param list<NatureTechnique> $natures */
    public function cibler(?Cycle $cycle, ?SousSysteme $sousSysteme, array $natures): void
    {
        if ($this->applique) {
            throw new \LogicException("Un acte appliqué n'est plus modifiable.");
        }
        $this->cycle = $cycle;
        $this->sousSysteme = $sousSysteme;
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

    public function saisir(Utilisateur $auteur): void
    {
        $this->saisiPar = $auteur;
    }

    /** @return list<mixed> de quoi reconnaître un changement */
    public function contenu(): array
    {
        $natures = array_map(static fn (NatureTechnique $n): ?int => $n->getId(), $this->getNatures());
        sort($natures);

        return [$this->typeExtension?->getId(), $this->reference, $this->dateActe->format('Y-m-d'), $this->objet, $this->pieceJointe?->getId(), $this->cycle?->getId(), $this->sousSysteme?->getId(), $natures];
    }

    /**
     * Définitif.
     *
     * @param array<string, list<array{code: string, libelle_fr: string, libelle_en: string|null}>> $avant
     * @param array<string, list<array{code: string, libelle_fr: string, libelle_en: string|null}>> $apres
     */
    public function appliquer(Utilisateur $auteur, \DateTimeImmutable $date, array $avant, array $apres): void
    {
        if ($this->applique || null === $this->typeExtension) {
            throw new \LogicException("Seule une extension s'applique, et une seule fois.");
        }
        $this->applique = true;
        $this->appliquePar = $auteur;
        $this->appliqueLe = $date;
        $this->etatAvant = $avant;
        $this->etatApres = $apres;
    }

    /** @return list<string> champs que l'application a vraiment changés */
    public function champsChanges(): array
    {
        $changes = [];
        foreach ($this->etatApres ?? [] as $champ => $apres) {
            if (array_column($this->etatAvant[$champ] ?? [], 'code') !== array_column($apres, 'code')) {
                $changes[] = $champ;
            }
        }

        return $changes;
    }

    public function getCycle(): ?Cycle
    {
        return $this->cycle;
    }

    public function getSousSysteme(): ?SousSysteme
    {
        return $this->sousSysteme;
    }

    /** @return list<NatureTechnique> */
    public function getNatures(): array
    {
        return array_values($this->natures->toArray());
    }

    public function getSaisiPar(): ?Utilisateur
    {
        return $this->saisiPar;
    }

    /** @return array<string, list<array{code: string, libelle_fr: string, libelle_en: string|null}>> */
    public function getEtatAvant(): array
    {
        return $this->etatAvant ?? [];
    }

    /** @return array<string, list<array{code: string, libelle_fr: string, libelle_en: string|null}>> */
    public function getEtatApres(): array
    {
        return $this->etatApres ?? [];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEtablissement(): Etablissement
    {
        return $this->etablissement;
    }

    public function getTypeActe(): TypeActe
    {
        return $this->typeActe;
    }

    public function getTypeExtension(): ?TypeExtension
    {
        return $this->typeExtension;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getDateActe(): \DateTimeImmutable
    {
        return $this->dateActe;
    }

    public function getObjet(): ?string
    {
        return $this->objet;
    }

    public function getPieceJointe(): ?PieceJointe
    {
        return $this->pieceJointe;
    }

    public function estApplique(): bool
    {
        return $this->applique;
    }

    public function getAppliquePar(): ?Utilisateur
    {
        return $this->appliquePar;
    }

    public function getAppliqueLe(): ?\DateTimeImmutable
    {
        return $this->appliqueLe;
    }

    public function getDirectionSaisie(): Direction
    {
        return $this->directionSaisie;
    }
}
