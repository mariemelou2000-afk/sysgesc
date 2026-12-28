<?php

declare(strict_types=1);

namespace App\Recherche\Entity;

use App\Recherche\Champ\Champ;
use App\Recherche\Operateur;
use App\Recherche\TypeFiltre;
use App\Referentiel\Entity\Referentiel;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Filtre du répertoire (RG-100). Le super-administrateur en change le libellé, l'ordre et l'état.
 * Le reste recopie la définition, qui seule fait foi : une permission ne se lève pas depuis la base.
 */
#[ORM\Entity]
#[ORM\Table(name: 'champ_filtrable')]
#[ORM\UniqueConstraint(name: 'uniq_champ_filtrable_source', columns: ['source', 'code'])]
class ChampFiltrable extends Referentiel
{
    #[ORM\Column(length: 30)]
    private string $groupe;

    #[ORM\Column(length: 10)]
    private TypeFiltre $type;

    /** « fixe », ou l'élément de liste dont vient le filtre : « commodite:ELECTRICITE ». */
    #[ORM\Column(length: 100)]
    private string $source;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $operateurs;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $permissionRequise;

    public function __construct(Champ $champ, string $libelleFr, ?string $libelleEn)
    {
        parent::__construct($champ->code, $libelleFr, $libelleEn);
        $this->marquerInitial();
        $this->recopier($champ);
    }

    public function recopier(Champ $champ): void
    {
        $this->groupe = $champ->groupe;
        $this->type = $champ->type;
        $this->source = $champ->source;
        $this->operateurs = array_map(static fn (Operateur $o): string => $o->value, $champ->operateurs);
        $this->permissionRequise = $champ->permission?->value;
    }

    public function getGroupe(): string
    {
        return $this->groupe;
    }

    public function getType(): TypeFiltre
    {
        return $this->type;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    /** @return list<string> */
    public function getOperateurs(): array
    {
        return $this->operateurs;
    }

    public function getPermissionRequise(): ?string
    {
        return $this->permissionRequise;
    }
}
