<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

/** Cause d'une connexion refusée, inscrite au journal. */
enum MotifRefus: string
{
    case CompteInconnu = 'COMPTE_INCONNU';
    case CompteDesactive = 'COMPTE_DESACTIVE';
    case CompteSuspendu = 'COMPTE_SUSPENDU';
    case CompteVerrouille = 'COMPTE_VERROUILLE';
    case MotDePasseFaux = 'MOT_DE_PASSE_FAUX';
    case ProvisoireExpire = 'PROVISOIRE_EXPIRE';
    case StatutEtablissement = 'STATUT_ETABLISSEMENT';

    /** Message propre à ce refus, seulement si le mot de passe était juste ; sinon, le même pour tous. */
    public function cle(): string
    {
        return match ($this) {
            self::ProvisoireExpire => 'connexion.provisoire_expire',
            self::StatutEtablissement => 'connexion.statut_etablissement',
            default => 'connexion.refusee',
        };
    }
}
