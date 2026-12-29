<?php

declare(strict_types=1);

namespace App\Audit\Attribut;

/** Mot de passe, jeton, établissements d'un autre périmètre… : le journal retient que la valeur a changé, jamais la valeur. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class DonneeSensible
{
}
