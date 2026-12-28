<?php

declare(strict_types=1);

namespace App\Immatriculation\Entity;

use App\Etablissement\Entity\Etablissement;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Correction exceptionnelle d'un matricule (US-042). La base n'accepte de changer un matricule que si la dernière
 * ligne de l'établissement l'annonce, et ces lignes ne se modifient ni ne se suppriment.
 */
#[ORM\Entity]
#[ORM\Table(name: 'matricule_historique')]
class MatriculeHistorique
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Etablissement $etablissement,
        #[ORM\Column(length: 20)]
        private string $ancienMatricule,
        #[ORM\Column(length: 20)]
        private string $nouveauMatricule,
        #[ORM\Column(type: Types::TEXT)]
        private string $motif,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'cree_par_id', nullable: false)]
        private Utilisateur $creePar,
        #[ORM\Column]
        private \DateTimeImmutable $creeLe,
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

    public function getAncienMatricule(): string
    {
        return $this->ancienMatricule;
    }

    public function getNouveauMatricule(): string
    {
        return $this->nouveauMatricule;
    }

    public function getMotif(): string
    {
        return $this->motif;
    }

    public function getCreePar(): Utilisateur
    {
        return $this->creePar;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
