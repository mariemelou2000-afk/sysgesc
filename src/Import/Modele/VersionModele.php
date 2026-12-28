<?php

declare(strict_types=1);

namespace App\Import\Modele;

/** Version des colonnes du modèle, inscrite dans une feuille masquée (RG-63). */
final readonly class VersionModele
{
    /** À augmenter quand une colonne est ajoutée, retirée ou change de sens. */
    public const int COURANTE = 1;
    public const string FEUILLE = '_modele';
    /** Première cellule de la feuille ; la version est dans la seconde. */
    public const string SIGNATURE = 'SYSGESC_IMPORT';
    /** Matricule de la ligne d'exemple, jamais importée. */
    public const array EXEMPLES = ['fr' => 'EXEMPLE', 'en' => 'EXAMPLE'];
}
