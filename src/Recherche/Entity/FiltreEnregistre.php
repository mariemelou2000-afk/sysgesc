<?php

declare(strict_types=1);

namespace App\Recherche\Entity;

use App\Recherche\PorteeFiltre;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Recherche nommée, privée ou partagée (US-093). */
#[ORM\Entity]
#[ORM\Table(name: 'filtre_enregistre')]
#[ORM\UniqueConstraint(columns: ['utilisateur_id', 'nom'])]
#[ORM\Index(fields: ['portee'])]
class FiltreEnregistre
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @param array{recherche: string, filtre: array<array-key, mixed>|null} $definition mots cherchés et arbre de filtres */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Utilisateur $utilisateur,
        #[ORM\Column(length: 100)]
        public string $nom,
        #[ORM\Column(type: Types::JSON)]
        public array $definition,
        #[ORM\Column(length: 10)]
        public PorteeFiltre $portee,
        #[ORM\Column]
        private \DateTimeImmutable $creeLe,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUtilisateur(): Utilisateur
    {
        return $this->utilisateur;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
