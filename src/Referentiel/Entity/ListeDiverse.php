<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Choix proposés par une commodité : le code n'est unique que dans sa liste. */
#[ORM\Entity]
#[ORM\Table(name: 'liste_diverse')]
#[ORM\UniqueConstraint(name: 'uniq_liste_diverse_code', columns: ['liste', 'code'])]
#[ORM\AttributeOverrides([new ORM\AttributeOverride(name: 'code', column: new ORM\Column(length: 64))])]
class ListeDiverse extends Referentiel
{
    /** Code du choix « Autres (à préciser) », le même dans toutes les listes : il demande une précision. */
    public const string AUTRE = 'AUTRE';

    public function __construct(
        string $code,
        string $libelleFr,
        ?string $libelleEn,
        #[ORM\Column(length: 64)]
        public string $liste,
    ) {
        parent::__construct($code, $libelleFr, $libelleEn);
    }
}
