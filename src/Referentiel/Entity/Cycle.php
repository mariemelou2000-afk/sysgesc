<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Cycles offerts, tels que codés dans le matricule. */
#[ORM\Entity]
#[ORM\Table(name: 'cycle')]
class Cycle extends Referentiel
{
    public function __construct(
        string $code,
        string $libelleFr,
        ?string $libelleEn,
        #[ORM\Column(length: 2, unique: true)]
        public string $codeMatricule,
    ) {
        parent::__construct($code, $libelleFr, $libelleEn);
    }

    /**
     * Offre-t-il au moins les mêmes cycles ? Le code du matricule le dit : un chiffre par cycle, 1 s'il est offert (docs/06).
     * Un code écrit autrement ne se compare pas : rien n'est alors refusé.
     */
    public function couvre(self $autre): bool
    {
        foreach ([$this, $autre] as $cycle) {
            if (1 !== preg_match('/^[01]{2}$/', $cycle->codeMatricule)) {
                return true;
            }
        }

        return array_all(str_split($autre->codeMatricule), fn (string $offert, int $rang): bool => $offert <= $this->codeMatricule[$rang]);
    }
}
