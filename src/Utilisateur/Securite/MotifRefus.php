<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

/** Cause d'une connexion refusée : inscrite au journal, jamais montrée à l'utilisateur. */
enum MotifRefus: string
{
    case CompteInconnu = 'COMPTE_INCONNU';
    case CompteDesactive = 'COMPTE_DESACTIVE';
    case CompteSuspendu = 'COMPTE_SUSPENDU';
    case CompteVerrouille = 'COMPTE_VERROUILLE';
    case MotDePasseFaux = 'MOT_DE_PASSE_FAUX';
}
