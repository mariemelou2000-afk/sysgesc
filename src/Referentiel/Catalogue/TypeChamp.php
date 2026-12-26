<?php

declare(strict_types=1);

namespace App\Referentiel\Catalogue;

/** Façon de saisir et d'afficher une colonne propre à une liste. */
enum TypeChamp: string
{
    case Texte = 'texte';
    case Nombre = 'nombre';
    case Booleen = 'booleen';
    /** Clé technique : énumération PHP documentée dans docs/04. */
    case Choix = 'choix';
    /** Un élément d'une autre liste. */
    case Lien = 'lien';
    /** Plusieurs éléments d'une autre liste. */
    case Liens = 'liens';
}
