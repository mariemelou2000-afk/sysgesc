<?php

declare(strict_types=1);

namespace App\Import\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Autre graphie d'un élément de liste, rencontrée dans des fichiers (docs/08 §4). */
#[ORM\Entity]
#[ORM\Table(name: 'alias_import')]
#[ORM\UniqueConstraint(name: 'uniq_alias_import', fields: ['liste', 'aliasNormalise'])]
class AliasImport
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        /** Nom de la table de la liste. */
        #[ORM\Column(length: 64)]
        private string $liste,
        /** Forme de Normalisation::cle(). */
        #[ORM\Column(length: 190)]
        private string $aliasNormalise,
        #[ORM\Column(length: 64)]
        private string $cibleCode,
        #[ORM\Column(length: 500, nullable: true)]
        private ?string $note = null,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getListe(): string
    {
        return $this->liste;
    }

    public function getAliasNormalise(): string
    {
        return $this->aliasNormalise;
    }

    public function getCibleCode(): string
    {
        return $this->cibleCode;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }
}
