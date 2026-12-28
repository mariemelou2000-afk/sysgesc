<?php

declare(strict_types=1);

namespace App\Codification;

/** Blocs du matricule qui viennent de la fiche (docs/06 §1) ; le numéro d'ordre et l'année sont à part. */
enum BlocMatricule: string
{
    case Localisation = 'localisation';
    case Ordre = 'ordre';
    case Type = 'type';
    case SousSysteme = 'sous_systeme';
    case Mode = 'mode';
    case Cycles = 'cycles';

    /** Élément de l'instantané qui porte le code du bloc. */
    public function porteur(): string
    {
        return self::Localisation === $this ? 'arrondissement' : $this->value;
    }

    /** @return list<string> éléments de l'instantané qui expliquent le bloc */
    public function elements(): array
    {
        return self::Localisation === $this ? ['region', 'departement', 'arrondissement'] : [$this->value];
    }
}
