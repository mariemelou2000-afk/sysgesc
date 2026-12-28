<?php

declare(strict_types=1);

namespace App\Recherche;

/** Nature d'un filtre (docs/04 §5 bis) : elle fixe les comparaisons possibles. */
enum TypeFiltre: string
{
    case Texte = 'TEXTE';
    case Liste = 'LISTE';
    /** Plusieurs valeurs par établissement. */
    case Multi = 'MULTI';
    case Booleen = 'BOOLEEN';
    case Nombre = 'NOMBRE';
    case Date = 'DATE';
    case Geo = 'GEO';

    /** @return non-empty-list<Operateur> le premier est proposé par défaut */
    public function operateurs(): array
    {
        return match ($this) {
            self::Texte => [Operateur::Contient, Operateur::CommencePar, Operateur::Egal, Operateur::Vide, Operateur::Rempli],
            self::Liste => [Operateur::Parmi, Operateur::Hors, Operateur::Vide, Operateur::Rempli],
            self::Multi => [Operateur::Un, Operateur::Tous, Operateur::Aucun],
            self::Booleen => [Operateur::Oui, Operateur::Non],
            self::Nombre => [Operateur::Minimum, Operateur::Maximum, Operateur::Entre, Operateur::Egal, Operateur::Different, Operateur::Vide, Operateur::Rempli],
            self::Date => [Operateur::Entre, Operateur::Apres, Operateur::Avant, Operateur::DerniersJours, Operateur::DerniersMois, Operateur::Vide, Operateur::Rempli],
            self::Geo => [Operateur::Rayon, Operateur::Rectangle],
        };
    }
}
