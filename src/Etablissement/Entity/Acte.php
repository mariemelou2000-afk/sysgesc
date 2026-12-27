<?php

declare(strict_types=1);

namespace App\Etablissement\Entity;

use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\TypeActe;
use App\Referentiel\Entity\TypeExtension;
use App\Utilisateur\Entity\Utilisateur;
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

    /** Effets de l'extension déclenchés : jalon 8 (US-070). */
    #[ORM\Column(options: ['default' => false])]
    private bool $applique = false;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'applique_par_id')]
    private ?Utilisateur $appliquePar = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $appliqueLe = null;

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
