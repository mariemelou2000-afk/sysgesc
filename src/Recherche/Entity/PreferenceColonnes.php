<?php

declare(strict_types=1);

namespace App\Recherche\Entity;

use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Colonnes choisies par un utilisateur pour une liste (US-092) ; sans ligne, celles par défaut. */
#[ORM\Entity]
#[ORM\Table(name: 'preference_colonnes')]
#[ORM\UniqueConstraint(columns: ['utilisateur_id', 'vue'])]
class PreferenceColonnes
{
    public const string ETABLISSEMENTS = 'ETABLISSEMENTS';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @param list<string> $colonnes codes, dans l'ordre d'affichage */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Utilisateur $utilisateur,
        #[ORM\Column(length: 30)]
        private string $vue,
        #[ORM\Column(type: Types::JSON)]
        public array $colonnes,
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

    public function getVue(): string
    {
        return $this->vue;
    }
}
