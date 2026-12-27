<?php

declare(strict_types=1);

namespace App\Codification;

use App\Codification\Entity\RegleCodeType;
use App\Referentiel\Entity\Referentiel;

/** Établissements immatriculés avec la valeur actuelle d'un code (RG-72) : leur matricule ne changera pas. */
interface CompteurEtablissements
{
    public function compter(Referentiel|RegleCodeType $element): int;
}
