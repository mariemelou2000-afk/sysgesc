<?php

declare(strict_types=1);

namespace App\Tests\Entites;

use App\Audit\ActionAudit;
use App\Audit\Attribut\DonneeSensible;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Entité de test : aucune entité métier n'existe au jalon 0. */
#[ORM\Entity]
#[ORM\Table(name: 'essai_fiche')]
class EssaiFiche
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $dateOuverture = null;

    #[ORM\Column]
    public ActionAudit $choix = ActionAudit::Creation;

    #[ORM\Column]
    #[DonneeSensible]
    public string $motDePasse = 'secret-initial';

    #[ORM\ManyToOne]
    public ?EssaiEtiquette $principale = null;

    /** @var Collection<int, EssaiEtiquette> */
    #[ORM\ManyToMany(targetEntity: EssaiEtiquette::class)]
    #[ORM\JoinTable(name: 'essai_fiche_etiquette')]
    #[ORM\JoinColumn(name: 'fiche_id')]
    #[ORM\InverseJoinColumn(name: 'etiquette_id')]
    public Collection $etiquettes;

    public function __construct(#[ORM\Column] public string $nom)
    {
        $this->etiquettes = new ArrayCollection();
    }
}
