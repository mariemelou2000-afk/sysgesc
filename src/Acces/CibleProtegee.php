<?php

declare(strict_types=1);

namespace App\Acces;

use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Secteur;

/** Ce que les règles d'accès lisent d'un établissement ; l'entité Etablissement l'implémente. */
interface CibleProtegee
{
    /** Null tant que l'établissement n'est pas enregistré. */
    public function getId(): ?int;

    public function getDirectionCourante(): Direction;

    /** Direction d'origine, jamais modifiée : elle garde la lecture après un transfert. */
    public function getDirectionCreation(): Direction;

    public function getSecteur(): Secteur;

    public function getBranche(): ?Branche;

    public function getTypeEnseignement(): TypeEnseignement;
}
