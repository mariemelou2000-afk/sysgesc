<?php

declare(strict_types=1);

namespace App\Tests\Entites;

use App\Audit\Attribut\NonAudite;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'essai_technique')]
#[NonAudite]
class EssaiTechnique
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;
}
