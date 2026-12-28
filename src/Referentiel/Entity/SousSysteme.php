<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** RG-46 : distinct du type. */
#[ORM\Entity]
#[ORM\Table(name: 'sous_systeme')]
class SousSysteme extends Referentiel
{
    /** Reçoit les niveaux de tous les sous-systèmes (RG-50) ; élément livré, donc de code figé. */
    public const string BILINGUE = 'BILINGUE';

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
