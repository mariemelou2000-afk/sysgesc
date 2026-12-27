<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Jour ou soir. */
#[ORM\Entity]
#[ORM\Table(name: 'mode_fonctionnement')]
class ModeFonctionnement extends Referentiel
{
    public function __construct(
        string $code,
        string $libelleFr,
        ?string $libelleEn,
        #[ORM\Column(length: 1, unique: true)]
        public string $codeMatricule,
    ) {
        parent::__construct($code, $libelleFr, $libelleEn);
    }
}
