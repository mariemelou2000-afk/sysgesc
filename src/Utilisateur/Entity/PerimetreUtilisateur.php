<?php

declare(strict_types=1);

namespace App\Utilisateur\Entity;

use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Secteur;
use Doctrine\ORM\Mapping as ORM;

/** Une ligne de périmètre (docs/03 §1). Jamais modifiée : elle est remplacée. */
#[ORM\Entity]
#[ORM\Table(name: 'perimetre_utilisateur')]
class PerimetreUtilisateur
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    private function __construct(
        #[ORM\ManyToOne(inversedBy: 'perimetres')]
        #[ORM\JoinColumn(nullable: false)]
        private Utilisateur $utilisateur,
        #[ORM\ManyToOne]
        private ?Direction $direction,
        /** Vide : public et privé. */
        #[ORM\Column(length: 10, nullable: true)]
        private ?Secteur $secteur,
        /** Vide : toutes les branches. */
        #[ORM\ManyToOne]
        private ?Branche $branche,
        /** Voit tout, sans rien modifier. */
        #[ORM\Column]
        private bool $globalLecture,
    ) {
    }

    public static function direction(Utilisateur $utilisateur, Direction $direction, ?Secteur $secteur = null, ?Branche $branche = null): self
    {
        return new self($utilisateur, $direction, $secteur, $branche, false);
    }

    public static function globalLecture(Utilisateur $utilisateur): self
    {
        return new self($utilisateur, null, null, null, true);
    }

    public function memeEtendue(self $autre): bool
    {
        return $this->direction === $autre->direction
            && $this->secteur === $autre->secteur
            && $this->branche === $autre->branche
            && $this->globalLecture === $autre->globalLecture;
    }

    /** Tout ce que voit et modifie $autre l'est aussi par cette ligne. */
    public function contient(self $autre): bool
    {
        if ($this->globalLecture || $autre->globalLecture) {
            return $this->globalLecture && $autre->globalLecture;
        }

        return $this->direction === $autre->direction
            && (null === $this->secteur || $this->secteur === $autre->secteur)
            && (null === $this->branche || $this->branche === $autre->branche);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUtilisateur(): Utilisateur
    {
        return $this->utilisateur;
    }

    public function getDirection(): ?Direction
    {
        return $this->direction;
    }

    public function getSecteur(): ?Secteur
    {
        return $this->secteur;
    }

    public function getBranche(): ?Branche
    {
        return $this->branche;
    }

    public function estGlobalLecture(): bool
    {
        return $this->globalLecture;
    }
}
