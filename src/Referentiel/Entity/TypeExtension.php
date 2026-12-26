<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use App\Referentiel\EffetExtension;
use Doctrine\ORM\Mapping as ORM;

/** RG-04. */
#[ORM\Entity]
#[ORM\Table(name: 'type_extension')]
class TypeExtension extends Referentiel
{
    public function __construct(
        string $code,
        string $libelleFr,
        ?string $libelleEn,
        #[ORM\Column(length: 30)]
        public EffetExtension $effet,
    ) {
        parent::__construct($code, $libelleFr, $libelleEn);
    }
}
