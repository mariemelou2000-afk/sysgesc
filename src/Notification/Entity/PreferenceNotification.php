<?php

declare(strict_types=1);

namespace App\Notification\Entity;

use App\Notification\Canal;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\Mapping as ORM;

/** Choix d'un utilisateur pour un type et un canal ; sans ligne, le canal est actif (docs/04 §5). */
#[ORM\Entity]
#[ORM\Table(name: 'preference_notification')]
#[ORM\UniqueConstraint(columns: ['utilisateur_id', 'type', 'canal'])]
class PreferenceNotification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Utilisateur $utilisateur,
        #[ORM\Column(length: 60)]
        private string $type,
        #[ORM\Column(length: 20)]
        private Canal $canal,
        #[ORM\Column]
        private bool $actif,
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

    public function getType(): string
    {
        return $this->type;
    }

    public function getCanal(): Canal
    {
        return $this->canal;
    }

    public function estActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): void
    {
        $this->actif = $actif;
    }
}
