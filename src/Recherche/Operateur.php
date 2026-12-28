<?php

declare(strict_types=1);

namespace App\Recherche;

/** Comparaisons proposées par les filtres (docs/13 §3.2). */
enum Operateur: string
{
    case Contient = 'contient';
    case CommencePar = 'commence_par';
    case Egal = 'egal';
    case Different = 'different';
    case Parmi = 'parmi';
    case Hors = 'hors';
    /** Au moins un de. */
    case Un = 'un';
    case Tous = 'tous';
    case Aucun = 'aucun';
    case Oui = 'oui';
    case Non = 'non';
    case Minimum = 'minimum';
    case Maximum = 'maximum';
    case Entre = 'entre';
    case Avant = 'avant';
    case Apres = 'apres';
    case DerniersJours = 'derniers_jours';
    case DerniersMois = 'derniers_mois';
    case Rayon = 'rayon';
    case Rectangle = 'rectangle';
    /** « Non renseigné », distinct de « non » (RG-52, RG-101). */
    case Vide = 'vide';
    case Rempli = 'rempli';

    public function sansValeur(): bool
    {
        return \in_array($this, [self::Oui, self::Non, self::Vide, self::Rempli], true);
    }
}
