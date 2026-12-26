<?php

declare(strict_types=1);

namespace App\Tests\Entites;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'essai_etiquette')]
class EssaiEtiquette
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    public function __construct(#[ORM\Column(unique: true)] public string $nom)
    {
    }
}
