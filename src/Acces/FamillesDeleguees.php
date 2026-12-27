<?php

declare(strict_types=1);

namespace App\Acces;

use App\Referentiel\Entity\FamilleNiveau;
use App\Utilisateur\Entity\Utilisateur;

/** Familles de niveaux dont la gestion est confiée aux directions d'un compte (RG-111). */
interface FamillesDeleguees
{
    /** @return list<FamilleNiveau> */
    public function pour(Utilisateur $compte): array;
}
