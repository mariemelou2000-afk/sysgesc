<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Commun\Langue\Libelleur;
use App\Referentiel\Entity\Referentiel;

/** Présentation d'un élément de liste dans l'API, dans la langue de l'utilisateur. */
final readonly class Liens
{
    public function __construct(private Libelleur $libelleur)
    {
    }

    /** @return ($element is null ? null : array{id: int|null, code: string, libelle: string}) */
    public function lien(?Referentiel $element): ?array
    {
        return null === $element ? null : ['id' => $element->getId(), 'code' => $element->getCode(), 'libelle' => $this->libelleur->libelle($element)];
    }
}
