<?php

declare(strict_types=1);

namespace App\Acces;

/** Permissions de docs/03 §3 ; la valeur est l'attribut à passer à isGranted(). */
enum Permission: string
{
    case EtablissementVoir = 'etablissement.voir';
    case EtablissementCreer = 'etablissement.creer';
    case EtablissementModifier = 'etablissement.modifier';
    case EtablissementSupprimer = 'etablissement.supprimer';
    case EtablissementExporter = 'etablissement.exporter';
    case ImmatriculationSoumettre = 'immatriculation.soumettre';
    case ImmatriculationValider = 'immatriculation.valider';
    case ActeSaisir = 'acte.saisir';
    case ActeAppliquer = 'acte.appliquer';
    case GpsProposer = 'gps.proposer';
    case GpsValider = 'gps.valider';
    case MediaTeleverser = 'media.televerser';
    case MediaValider = 'media.valider';
    case ExtensionTechniqueInitier = 'extension_technique.initier';
    case CompteEtablissementGerer = 'compte_etablissement.gerer';
    case AttestationGenerer = 'attestation.generer';
    case AttestationSuivre = 'attestation.suivre';
    case AttestationAnnuler = 'attestation.annuler';
    case DonneesPersonnellesVoir = 'donnees_personnelles.voir';
    case MatriculeCorrectionExceptionnelle = 'matricule.correction_exceptionnelle';
    case UtilisateurDeleguer = 'utilisateur.deleguer';
    case FiltreEnregistrer = 'filtre.enregistrer';
    case FiltrePartager = 'filtre.partager';
    case ProximiteVerifier = 'proximite.verifier';
    case ImportLancer = 'import.lancer';
    case ReferentielGererFamille = 'referentiel.gerer_famille';
    case ReferentielGerer = 'referentiel.gerer';
    case CodificationGerer = 'codification.gerer';
    case AuditVoir = 'audit.voir';

    public function portee(): Portee
    {
        return match ($this) {
            self::EtablissementVoir, self::EtablissementExporter, self::DonneesPersonnellesVoir => Portee::Lecture,
            self::ExtensionTechniqueInitier => Portee::ExtensionTechnique,
            self::UtilisateurDeleguer, self::FiltreEnregistrer, self::FiltrePartager, self::ProximiteVerifier,
            self::ImportLancer, self::ReferentielGererFamille, self::ReferentielGerer, self::CodificationGerer,
            self::AuditVoir => Portee::SansCible,
            // Par défaut, le plus strict : une permission oubliée ici suit la règle d'écriture.
            default => Portee::Ecriture,
        };
    }
}
