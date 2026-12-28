<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Etablissement\Entity\Etablissement;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Ce qu'un validateur a relu avant d'attribuer le matricule : ensuite, seul un validateur le modifie (docs/12, 28/12/2026).
 * S'ajoute au droit propre à chaque rubrique, sans le remplacer.
 */
final readonly class DonneesValidees
{
    /** S'y ajoutent les arrêtés de création et d'ouverture, avec leurs pièces ; les extensions restent libres. */
    public const array RUBRIQUES = ['identite', 'localisation', 'profil', 'fondateur'];

    public function __construct(private Droits $droits)
    {
    }

    public function modifiables(Etablissement $etablissement, Utilisateur $compte): bool
    {
        return StatutDossier::Valide !== $etablissement->getStatutDossier()
            || $this->droits->permet($compte, Permission::ImmatriculationValider, $etablissement);
    }

    /** À appeler une fois la fiche verrouillée en base et relue. */
    public function exiger(Etablissement $etablissement, Utilisateur $compte): void
    {
        if (!$this->modifiables($etablissement, $compte)) {
            throw new AccessDeniedException();
        }
    }
}
