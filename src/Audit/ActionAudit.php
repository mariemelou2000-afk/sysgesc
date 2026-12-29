<?php

declare(strict_types=1);

namespace App\Audit;

enum ActionAudit: string
{
    case Creation = 'CREATION';
    case Modification = 'MODIFICATION';
    case Suppression = 'SUPPRESSION';
    case Connexion = 'CONNEXION';
    case ConnexionRefusee = 'CONNEXION_REFUSEE';
    case Deconnexion = 'DECONNEXION';
    case Export = 'EXPORT';
    case Telechargement = 'TELECHARGEMENT';
    /** Lancement et fin d'un import ; chaque fiche écrite a aussi sa propre entrée. */
    case Import = 'IMPORT';
    /** Vérification de proximité, première lecture hors du périmètre (RG-106). */
    case Proximite = 'PROXIMITE';
    /** Recherche d'un établissement de la DESG par la DESTP, seconde lecture hors du périmètre (docs/03, exception B). */
    case RechercheCiblee = 'RECHERCHE_CIBLEE';
}
