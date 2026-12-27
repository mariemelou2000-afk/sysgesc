<?php

declare(strict_types=1);

namespace App\Acces;

use App\Utilisateur\Role;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Matrice rôle × permission de docs/03 §3, seul endroit où elle est déclarée. */
final readonly class Matrice
{
    /** Rôles autorisés, en plus de SUPER_ADMIN qui détient toutes les permissions. */
    private const array ROLES = [
        'etablissement.voir' => [Role::Directeur, Role::Responsable, Role::Agent, Role::Consultation, Role::Etablissement],
        'etablissement.creer' => [Role::Directeur, Role::Responsable, Role::Agent],
        // ETABLISSEMENT : champs de ChampsEtablissement seulement.
        'etablissement.modifier' => [Role::Directeur, Role::Responsable, Role::Agent, Role::Etablissement],
        'etablissement.supprimer' => [Role::Directeur, Role::Responsable],
        'etablissement.exporter' => [Role::Directeur, Role::Responsable, Role::Agent, Role::Consultation],
        'immatriculation.soumettre' => [Role::Directeur, Role::Responsable, Role::Agent],
        'immatriculation.valider' => [Role::Directeur, Role::Responsable],
        'acte.saisir' => [Role::Directeur, Role::Responsable, Role::Agent],
        'acte.appliquer' => [Role::Directeur, Role::Responsable],
        'gps.proposer' => [Role::Directeur, Role::Responsable, Role::Agent, Role::Etablissement],
        'gps.valider' => [Role::Directeur, Role::Responsable, Role::Agent],
        'media.televerser' => [Role::Directeur, Role::Responsable, Role::Agent, Role::Etablissement],
        'media.valider' => [Role::Directeur, Role::Responsable, Role::Agent],
        'extension_technique.initier' => [Role::Directeur, Role::Responsable, Role::Agent],
        'compte_etablissement.gerer' => [Role::Directeur, Role::Responsable, Role::Agent],
        'attestation.generer' => [Role::Directeur, Role::Responsable, Role::Agent],
        'attestation.suivre' => [Role::Directeur, Role::Responsable, Role::Agent],
        'attestation.annuler' => [Role::Directeur],
        'donnees_personnelles.voir' => [Role::Directeur, Role::Responsable, Role::Agent, Role::Consultation],
        'matricule.correction_exceptionnelle' => [],
        // RESPONSABLE : si le compte y est autorisé (peut_deleguer).
        'utilisateur.deleguer' => [Role::Directeur, Role::Responsable],
        'filtre.enregistrer' => [Role::Directeur, Role::Responsable, Role::Agent, Role::Consultation],
        'filtre.partager' => [Role::Directeur, Role::Responsable],
        'proximite.verifier' => [Role::Directeur, Role::Responsable, Role::Agent, Role::Consultation],
        'import.lancer' => [Role::Directeur, Role::Responsable],
        // Si une famille est déléguée à la direction ; RESPONSABLE : si habilité (peut_gerer_referentiels).
        'referentiel.gerer_famille' => [Role::Directeur, Role::Responsable],
        'referentiel.gerer' => [],
        'codification.gerer' => [],
        'audit.voir' => [Role::Directeur],
    ];

    public function __construct(
        #[Autowire(param: 'app.permissions.consultation_donnees_personnelles')]
        private bool $consultationDonneesPersonnelles,
        #[Autowire(param: 'app.permissions.import_delegue')]
        private bool $importDelegue,
    ) {
    }

    public function accorde(Role $role, Permission $permission): bool
    {
        if (Role::SuperAdmin === $role) {
            return true;
        }

        return \in_array($role, self::ROLES[$permission->value], true) && match (true) {
            Permission::DonneesPersonnellesVoir === $permission && Role::Consultation === $role => $this->consultationDonneesPersonnelles,
            Permission::ImportLancer === $permission => $this->importDelegue,
            default => true,
        };
    }
}
