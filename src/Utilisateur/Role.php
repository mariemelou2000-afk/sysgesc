<?php

declare(strict_types=1);

namespace App\Utilisateur;

/** Clés techniques des rôles (docs/03 §2). */
enum Role: string
{
    case SuperAdmin = 'SUPER_ADMIN';
    case Directeur = 'DIRECTEUR';
    case Responsable = 'RESPONSABLE';
    case Agent = 'AGENT';
    case Consultation = 'CONSULTATION';
    case Etablissement = 'ETABLISSEMENT';

    /** Ordre des rôles pour la délégation (docs/03 §6) : chacun détient au moins les permissions du précédent. */
    public function rang(): int
    {
        return match ($this) {
            self::Etablissement => 0,
            self::Consultation => 1,
            self::Agent => 2,
            self::Responsable => 3,
            self::Directeur => 4,
            self::SuperAdmin => 5,
        };
    }
}
