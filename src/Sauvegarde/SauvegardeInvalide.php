<?php

declare(strict_types=1);

namespace App\Sauvegarde;

/** Sauvegarde inutilisable ; la clé se trouve sous « commande.sauvegarde.raison ». */
final class SauvegardeInvalide extends \RuntimeException
{
    public function __construct(public readonly string $cle, public readonly string $objet = '')
    {
        parent::__construct("$cle $objet");
    }
}
