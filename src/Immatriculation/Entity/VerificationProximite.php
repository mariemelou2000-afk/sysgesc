<?php

declare(strict_types=1);

namespace App\Immatriculation\Entity;

use App\Audit\Attribut\DonneeSensible;
use App\Geographie\Proximite\Centre;
use App\Geographie\Proximite\TypeCentre;
use App\Geographie\Proximite\Voisinage;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Vérification de proximité gardée avec le dossier (US-099, RG-108). Elle dit ce que l'on savait ce jour-là : une
 * nouvelle s'ajoute, l'ancienne ne change pas. Son centre est toujours l'établissement du dossier.
 *
 * @phpstan-import-type Voisin from Voisinage
 * @phpstan-import-type SansPosition from Voisinage
 */
#[ORM\Entity]
#[ORM\Table(name: 'verification_proximite')]
class VerificationProximite
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 15)]
    private TypeCentre $typeCentre;

    #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 6)]
    private string $latitudeCentre;

    #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 6)]
    private string $longitudeCentre;

    #[ORM\Column]
    private int $rayonM;

    /** @var list<Voisin> en codes ; la présentation dépend de qui lit (RG-106) : le journal, lu sans ce filtre, n'en garde que le nombre */
    #[ORM\Column(type: Types::JSON)]
    #[DonneeSensible]
    private array $resultats;

    #[ORM\Column]
    private int $nombreTrouves;

    /** @var SansPosition|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $sansPosition;

    /** Du validateur. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $commentaire = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private DossierImmatriculation $dossier,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Utilisateur $utilisateur,
        Centre $centre,
        Voisinage $voisinage,
        #[ORM\Column]
        private \DateTimeImmutable $creeLe,
    ) {
        $this->typeCentre = $centre->type;
        $this->latitudeCentre = number_format($centre->latitude, 6, '.', '');
        $this->longitudeCentre = number_format($centre->longitude, 6, '.', '');
        $this->rayonM = $voisinage->rayonM;
        $this->resultats = $voisinage->voisins;
        $this->nombreTrouves = $voisinage->total;
        $this->sansPosition = $voisinage->sansPosition;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDossier(): DossierImmatriculation
    {
        return $this->dossier;
    }

    public function getUtilisateur(): Utilisateur
    {
        return $this->utilisateur;
    }

    public function getTypeCentre(): TypeCentre
    {
        return $this->typeCentre;
    }

    /** @return array{latitude: float, longitude: float} */
    public function getCentre(): array
    {
        return ['latitude' => (float) $this->latitudeCentre, 'longitude' => (float) $this->longitudeCentre];
    }

    public function getVoisinage(): Voisinage
    {
        return new Voisinage($this->rayonM, $this->resultats, $this->nombreTrouves, $this->sansPosition);
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
