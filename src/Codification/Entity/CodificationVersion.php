<?php

declare(strict_types=1);

namespace App\Codification\Entity;

use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** État numéroté des codes du matricule : chaque changement de code en crée un (docs/06 §4 bis). */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'codification_version')]
class CodificationVersion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(unique: true)]
        private int $numero,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $commentaire,
        /** Vide pour le chargement initial, fait en ligne de commande. */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'cree_par_id')]
        private ?Utilisateur $creePar,
        #[ORM\Column]
        private \DateTimeImmutable $creeLe,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumero(): int
    {
        return $this->numero;
    }

    public function getCommentaire(): ?string
    {
        return $this->commentaire;
    }

    public function getCreePar(): ?Utilisateur
    {
        return $this->creePar;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
