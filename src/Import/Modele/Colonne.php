<?php

declare(strict_types=1);

namespace App\Import\Modele;

/**
 * Colonnes du fichier d'import (docs/08 §3), dans l'ordre du modèle. La valeur est aussi reconnue comme en-tête ;
 * les en-têtes français et anglais sont dans translations/import.*.yaml, « colonne.* ».
 */
enum Colonne: string
{
    case Matricule = 'matricule';
    case Nom = 'nom';
    case Ordre = 'ordre';
    case TypeEnseignement = 'type_enseignement';
    case Branche = 'branche';
    case NaturesTechniques = 'natures_techniques';
    case SousSysteme = 'sous_systeme';
    case Cycles = 'cycles';
    case ModeFonctionnement = 'mode_fonctionnement';
    case Regime = 'regime';
    case RefCreation = 'ref_creation';
    case DateCreation = 'date_creation';
    case RefOuverture = 'ref_ouverture';
    case DateOuverture = 'date_ouverture';
    case RefTransformation = 'ref_transformation';
    case DateTransformation = 'date_transformation';
    case Region = 'region';
    case Departement = 'departement';
    case Arrondissement = 'arrondissement';
    case Zone = 'zone';
    case Ville = 'ville';
    case Chefferie = 'chefferie';
    case Adresse = 'adresse';
    case Latitude = 'latitude';
    case Longitude = 'longitude';
    case Telephone = 'telephone';
    case Email = 'email';
    case SiteWeb = 'site_web';
    case Statut = 'statut';
    case DateStatut = 'date_statut';
    case RaisonNonFonctionnel = 'raison_non_fonctionnel';
    case FondateurType = 'fondateur_type';
    case FondateurNom = 'fondateur_nom';
    case FondateurTelephone = 'fondateur_telephone';
    case FondateurProfession = 'fondateur_profession';
    case FondateurEmail = 'fondateur_email';
    case FondateurSexe = 'fondateur_sexe';
    case ChefNom = 'chef_nom';
    case ChefTelephone = 'chef_telephone';
    case ChefEmail = 'chef_email';
    case ChefPriseFonction = 'chef_prise_fonction';
    case NumeroRn = 'numero_rn';
    case DateRn = 'date_rn';
    case DirectionCreation = 'direction_creation';

    /** Sans elles, aucune ligne ne peut être reprise : la correspondance doit les désigner. */
    public const array INDISPENSABLES = [self::Matricule, self::Nom, self::Ordre, self::TypeEnseignement];

    /** Signalée comme obligatoire dans le modèle ; vide, la fiche est « à compléter » (docs/12, 28/12/2026). */
    public function estAttendue(): bool
    {
        return \in_array($this, [
            ...self::INDISPENSABLES, self::SousSysteme, self::Cycles, self::ModeFonctionnement, self::RefCreation, self::DateCreation,
            self::RefOuverture, self::DateOuverture, self::Arrondissement,
        ], true);
    }

    public function estDate(): bool
    {
        return \in_array($this, [self::DateCreation, self::DateOuverture, self::DateTransformation, self::DateStatut, self::ChefPriseFonction, self::DateRn], true);
    }

    /** Liste qui donne les valeurs permises, sous le nom de sa table. */
    public function liste(): ?string
    {
        return match ($this) {
            self::Ordre => 'ordre', self::TypeEnseignement => 'type_enseignement', self::Branche => 'branche', self::NaturesTechniques => 'nature_technique',
            self::SousSysteme => 'sous_systeme', self::Cycles => 'cycle', self::ModeFonctionnement => 'mode_fonctionnement', self::Regime => 'regime',
            self::Region => 'region', self::Departement => 'departement', self::Arrondissement => 'arrondissement', self::Zone => 'zone',
            self::Statut => 'statut_etablissement', self::RaisonNonFonctionnel => 'raison_non_fonctionnel', self::DirectionCreation => 'direction',
            default => null,
        };
    }
}
