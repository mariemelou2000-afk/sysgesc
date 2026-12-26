<?php

declare(strict_types=1);

namespace App\Utilisateur;

/** Clés techniques des rôles (docs/03 §2). Seul SUPER_ADMIN ouvre des droits avant le jalon 2. */
enum Role: string
{
    case SuperAdmin = 'SUPER_ADMIN';
    case Directeur = 'DIRECTEUR';
    case Responsable = 'RESPONSABLE';
    case Agent = 'AGENT';
    case Consultation = 'CONSULTATION';
    case Etablissement = 'ETABLISSEMENT';
}
