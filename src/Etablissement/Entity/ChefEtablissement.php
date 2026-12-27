<?php

declare(strict_types=1);

namespace App\Etablissement\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Chef d'établissement, actuel, passé ou à venir (RG-36). Données personnelles. */
#[ORM\Entity]
#[ORM\Table(name: 'chef_etablissement')]
#[ORM\UniqueConstraint(name: 'uniq_chef_prise_fonction', fields: ['etablissement', 'datePriseFonction'])]
class ChefEtablissement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Etablissement $etablissement,
        #[ORM\Column(length: 200)]
        public string $nom,
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        public \DateTimeImmutable $datePriseFonction,
        #[ORM\Column(length: 30, nullable: true)]
        public ?string $telephone = null,
        #[ORM\Column(length: 180, nullable: true)]
        public ?string $email = null,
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
}
