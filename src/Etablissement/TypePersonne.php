<?php

declare(strict_types=1);

namespace App\Etablissement;

/** RG-35 : pilote les champs du fondateur. */
enum TypePersonne: string
{
    case Physique = 'PHYSIQUE';
    case Morale = 'MORALE';
}
