<?php

declare(strict_types=1);

namespace App\Etablissement\Entity;

use App\Referentiel\Entity\RaisonNonFonctionnel;
use App\Referentiel\Entity\StatutEtablissement;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Un statut pris par l'établissement, y compris l'actuel (RG-22). Jamais modifié ; seul le premier peut être remplacé, pendant la création. */
#[ORM\Entity]
#[ORM\Table(name: 'statut_historique')]
class StatutHistorique
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Etablissement $etablissement;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private StatutEtablissement $statut;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $depuis;

    #[ORM\ManyToOne]
    private ?RaisonNonFonctionnel $raisonNonFonctionnel;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $raisonAutre;

    /** Relève le statut actuel de la fiche. */
    public function __construct(
        Etablissement $etablissement,
        /** Vide : hors de l'écran (import). */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'cree_par_id')]
        private ?Utilisateur $creePar,
        #[ORM\Column]
        private \DateTimeImmutable $creeLe,
    ) {
        $this->etablissement = $etablissement;
        $this->statut = $etablissement->getStatut();
        $this->depuis = $etablissement->getStatutDepuis();
        $this->raisonNonFonctionnel = $etablissement->getRaisonNonFonctionnel();
        $this->raisonAutre = $etablissement->getRaisonAutre();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEtablissement(): Etablissement
    {
        return $this->etablissement;
    }

    public function getStatut(): StatutEtablissement
    {
        return $this->statut;
    }

    public function getDepuis(): \DateTimeImmutable
    {
        return $this->depuis;
    }

    public function getRaisonNonFonctionnel(): ?RaisonNonFonctionnel
    {
        return $this->raisonNonFonctionnel;
    }

    public function getRaisonAutre(): ?string
    {
        return $this->raisonAutre;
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
