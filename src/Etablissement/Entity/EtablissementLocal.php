<?php

declare(strict_types=1);

namespace App\Etablissement\Entity;

use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\TypeLocal;
use Doctrine\ORM\Mapping as ORM;

/**
 * Nombre de locaux d'un type ; zéro : aucun ; sans ligne : non renseigné. L'état et les matériaux relèvent de la saisie annuelle.
 * La base accepte deux lignes sans spécialité : Equipements les écarte, fiche verrouillée.
 */
#[ORM\Entity]
#[ORM\Table(name: 'etablissement_local')]
#[ORM\UniqueConstraint(name: 'uniq_etablissement_local', fields: ['etablissement', 'typeLocal', 'specialite'])]
class EtablissementLocal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Etablissement $etablissement,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private TypeLocal $typeLocal,
        /** Atelier seulement : la spécialité qu'il sert (RG-110). */
        #[ORM\ManyToOne]
        private ?Specialite $specialite,
        #[ORM\Column]
        public int $nombre,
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

    public function getTypeLocal(): TypeLocal
    {
        return $this->typeLocal;
    }

    public function getSpecialite(): ?Specialite
    {
        return $this->specialite;
    }

    public function cle(): string
    {
        return self::composer((int) $this->typeLocal->getId(), $this->specialite?->getId());
    }

    public static function composer(int $type, ?int $specialite): string
    {
        return $type.'-'.(int) $specialite;
    }
}
