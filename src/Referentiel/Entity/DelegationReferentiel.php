<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Direction autorisée à gérer les listes d'une famille (RG-111). Aucun droit n'en découle avant US-025. */
#[ORM\Entity]
#[ORM\Table(name: 'delegation_referentiel')]
#[ORM\UniqueConstraint(name: 'uniq_delegation_referentiel', columns: ['direction_id', 'famille_niveau_id'])]
class DelegationReferentiel
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public Direction $direction,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public FamilleNiveau $familleNiveau,
        #[ORM\Column(options: ['default' => false])]
        public bool $actif = false,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
