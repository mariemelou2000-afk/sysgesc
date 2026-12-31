<?php

declare(strict_types=1);

namespace App\Recherche\Champ;

use App\Acces\Permission;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\ChefEtablissement;
use App\Etablissement\Entity\ClasseOuverte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\EtablissementLocal;
use App\Etablissement\Entity\Fondateur;
use App\Etablissement\Entity\Media;
use App\Etablissement\Entity\PositionGps;
use App\Recherche\Operateur;
use App\Recherche\TypeFiltre as T;
use App\Referentiel\Entity\CategorieMedia;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypeLocal;
use App\Referentiel\Secteur;
use App\Utilisateur\Entity\Utilisateur;

/**
 * Filtres tirés des colonnes de la fiche et des tables liées (docs/13 §3.1). Un champ de la saisie annuelle
 * s'ajoutera ici sans rien changer d'autre. « Dernier contact » n'y est pas : aucune donnée ne le porte.
 */
final readonly class ChampsFixes
{
    /** Paramètres que la traduction remplit quand une condition les cite. */
    public const string AUJOURDHUI = ':aujourdhui';
    public const string GALERIE_MINIMUM = ':galerie_minimum';
    /** Remplacé par le périmètre du compte sur « x » : un doublon hors périmètre ne se révèle pas (docs/12, 27/12/2026). */
    public const string PERIMETRE = '{perimetre}';
    /**
     * Chef en poste : la prise de fonction la plus récente, sans les nominations à venir (RG-36).
     * L'égalité de date suit l'index unique : « aucune plus récente » prenait vingt secondes sans statistiques à jour.
     */
    public const string CHEF_EN_POSTE = ChefEtablissement::class.' x WHERE x.etablissement = e'
        .' AND x.datePriseFonction = (SELECT MAX(xb.datePriseFonction) FROM '.ChefEtablissement::class.' xb WHERE xb.etablissement = e AND xb.datePriseFonction <= '.self::AUJOURDHUI.')';
    public const string FONDATEUR = Fondateur::class.' x WHERE x.etablissement = e';
    private const string MEDIAS = Media::class.' x JOIN x.categorieMedia xc WHERE x.etablissement = e';
    private const array NOMBRE_CONNU = [Operateur::Minimum, Operateur::Maximum, Operateur::Entre, Operateur::Egal, Operateur::Different];

    /** @return list<Champ> */
    public static function tous(): array
    {
        return [
            ...self::identite(), ...self::matricule(), ...self::actes(), ...self::statut(), ...self::localisation(),
            ...self::personnes(), ...self::classes(), ...self::site(), ...self::medias(), ...self::tracabilite(),
        ];
    }

    public static function acte(string $type): string
    {
        return Acte::class." x JOIN x.typeActe xc WHERE x.etablissement = e AND xc.code = '$type'";
    }

    /** @return list<Champ> */
    private static function identite(): array
    {
        $g = 'identite';

        return [
            new Champ('NOM', $g, T::Texte, 'e.nom'),
            new Champ('DEVISE', $g, T::Texte, 'e.devise'),
            new Champ('ORDRE', $g, T::Liste, 'e.ordre', liste: 'ordre', lien: true),
            new Champ('SECTEUR', $g, T::Liste, 'o.secteur', liste: 'secteur'),
            new Champ('TYPE_ENSEIGNEMENT', $g, T::Liste, 'e.typeEnseignement', liste: 'type_enseignement', lien: true),
            new Champ('BRANCHE', $g, T::Liste, 'e.branche', liste: 'branche', lien: true),
            new Champ('SOUS_SYSTEME', $g, T::Liste, 'e.sousSysteme', liste: 'sous_systeme', lien: true),
            new Champ('CYCLE', $g, T::Liste, 'e.cycle', liste: 'cycle', lien: true),
            new Champ('MODE_FONCTIONNEMENT', $g, T::Liste, 'e.modeFonctionnement', liste: 'mode_fonctionnement', lien: true),
            new Champ('REGIME', $g, T::Liste, 'e.regime', liste: 'regime', lien: true),
            new Champ('NATURES', $g, T::Multi, 'xc.id', Etablissement::class.' x JOIN x.natures xc WHERE x.id = e.id', 'nature_technique', lien: true),
            new Champ('DIRECTION', $g, T::Liste, 'e.directionCourante', liste: 'direction', lien: true),
            new Champ('DIRECTION_CREATION', $g, T::Liste, 'e.directionCreation', liste: 'direction', lien: true),
            new Champ('TRANSFERE', $g, T::Booleen, 'e.directionCourante <> e.directionCreation'),
        ];
    }

    /** @return list<Champ> composantes : celles de l'instantané, donc du matricule tel qu'il a été attribué */
    private static function matricule(): array
    {
        $g = 'matricule';
        $composantes = [];
        foreach ([
            'REGION' => ['region', 'region'], 'ARRONDISSEMENT' => ['arrondissement', 'arrondissement'], 'ORDRE' => ['ordre', 'ordre'],
            'TYPE' => ['type', 'type_enseignement'], 'SOUS_SYSTEME' => ['sous_systeme', 'sous_systeme'],
            'MODE' => ['mode', 'mode_fonctionnement'], 'CYCLES' => ['cycles', 'cycle'],
        ] as $code => [$bloc, $liste]) {
            $composantes[] = new Champ("MATRICULE_$code", $g, T::Liste, "JSON_VALEUR(e.matriculeInstantane, '$.$bloc.code')", liste: $liste, renseigne: "JSON_VALEUR(e.matriculeInstantane, '$.$bloc.code') <> ''");
        }

        return [
            new Champ('MATRICULE', $g, T::Texte, 'e.matricule'),
            ...$composantes,
            new Champ('ANNEE_OUVERTURE', $g, T::Nombre, 'e.anneeOuvertureMatricule'),
            new Champ('NUMERO_ORDRE', $g, T::Nombre, 'e.numeroOrdre'),
            new Champ('MATRICULE_IMPORTE', $g, T::Booleen, 'e.matriculeImporte = TRUE'),
            new Champ('MATRICULE_NON_CONFORME', $g, T::Booleen, 'e.matriculeConforme IS NOT NULL AND e.matriculeConforme = FALSE'),
            new Champ('NUMERO_RN', $g, T::Texte, 'e.numeroRn'),
            new Champ('DATE_RN', $g, T::Date, 'e.dateRn'),
        ];
    }

    /** @return list<Champ> */
    private static function actes(): array
    {
        $g = 'actes';

        return [
            new Champ('DATE_CREATION', $g, T::Date, 'x.dateActe', self::acte(Acte::CREATION)),
            new Champ('DATE_OUVERTURE', $g, T::Date, 'x.dateActe', self::acte(Acte::OUVERTURE)),
            new Champ('ANCIENNETE', $g, T::Nombre, 'ANNEES_ENTRE(x.dateActe, '.self::AUJOURDHUI.')', self::acte(Acte::OUVERTURE)),
            new Champ('A_EXTENSION', $g, T::Booleen, 'EXISTS (SELECT x.id FROM '.self::acte(Acte::EXTENSION).')'),
            new Champ('DATE_EXTENSION', $g, T::Date, 'x.dateActe', self::acte(Acte::EXTENSION)),
            new Champ('TYPE_EXTENSION', $g, T::Multi, 'x.typeExtension', Acte::class.' x WHERE x.etablissement = e', 'type_extension', lien: true),
            new Champ('REFERENCE_ACTE', $g, T::Texte, 'x.reference', Acte::class.' x WHERE x.etablissement = e'),
        ];
    }

    /** @return list<Champ> */
    private static function statut(): array
    {
        $g = 'statut';

        return [
            new Champ('STATUT', $g, T::Liste, 'e.statut', liste: 'statut_etablissement', lien: true),
            new Champ('RAISON_NON_FONCTIONNEL', $g, T::Liste, 'e.raisonNonFonctionnel', liste: 'raison_non_fonctionnel', lien: true),
            new Champ('STATUT_DEPUIS', $g, T::Date, 'e.statutDepuis'),
            new Champ('STATUT_DOSSIER', $g, T::Liste, 'e.statutDossier', liste: 'statut_dossier'),
            new Champ('IMMATRICULE', $g, T::Booleen, 'e.matricule IS NOT NULL'),
        ];
    }

    /** @return list<Champ> */
    private static function localisation(): array
    {
        $g = 'localisation';
        $attente = 'EXISTS (SELECT x.id FROM '.PositionGps::class." x WHERE x.etablissement = e AND x.statut = 'EN_ATTENTE')";

        return [
            new Champ('REGION', $g, T::Liste, 'd.region', liste: 'region', lien: true),
            new Champ('DEPARTEMENT', $g, T::Liste, 'a.departement', liste: 'departement', lien: true),
            new Champ('ARRONDISSEMENT', $g, T::Liste, 'e.arrondissement', liste: 'arrondissement', lien: true),
            new Champ('ZONE', $g, T::Liste, 'e.zone', liste: 'zone', lien: true),
            new Champ('VILLE', $g, T::Texte, 'e.ville'),
            new Champ('CHEFFERIE', $g, T::Texte, 'e.chefferie'),
            // Une position validée peut coexister avec une nouvelle qui attend.
            new Champ('POSITION', $g, T::Multi, '', liste: 'position', operateurs: [Operateur::Un, Operateur::Aucun], cas: [
                'AUCUNE' => "e.latitudeCourante IS NULL AND NOT $attente",
                'EN_ATTENTE' => $attente,
                'VALIDEE' => 'e.latitudeCourante IS NOT NULL',
            ]),
            new Champ('LIEU', $g, T::Geo, ''),
        ];
    }

    /** @return list<Champ> */
    private static function personnes(): array
    {
        $g = 'personnes';
        $p = Permission::DonneesPersonnellesVoir;

        return [
            new Champ('FONDATEUR_TYPE', $g, T::Liste, 'x.typePersonne', self::FONDATEUR, 'type_personne', $p),
            new Champ('FONDATEUR_NOM', $g, T::Texte, 'COALESCE(x.nom, x.raisonSociale)', self::FONDATEUR, permission: $p, renseigne: 'x.id IS NOT NULL'),
            new Champ('FONDATEUR_REPRESENTANT', $g, T::Texte, 'x.representantLegal', self::FONDATEUR, permission: $p),
            new Champ('FONDATEUR_SEXE', $g, T::Liste, 'x.sexe', self::FONDATEUR, 'sexe', $p),
            new Champ('FONDATEUR_PROFESSION', $g, T::Texte, 'x.profession', self::FONDATEUR, permission: $p),
            new Champ('CHEF_NOM', $g, T::Texte, 'x.nom', self::CHEF_EN_POSTE, permission: $p),
            new Champ('CHEF_DEPUIS', $g, T::Date, 'x.datePriseFonction', self::CHEF_EN_POSTE, permission: $p),
            // Dès qu'un chef a pris ses fonctions, il y en a un en poste : chercher le plus récent serait inutile, et très lent.
            new Champ('SANS_CHEF', $g, T::Booleen, 'NOT EXISTS (SELECT x.id FROM '.ChefEtablissement::class.' x WHERE x.etablissement = e AND x.datePriseFonction <= '.self::AUJOURDHUI.')', permission: $p),
            new Champ('TELEPHONE', $g, T::Texte, 'e.telephone', permission: $p),
            new Champ('EMAIL', $g, T::Texte, 'e.email', permission: $p),
            new Champ('ADRESSE', $g, T::Texte, 'e.adresse', permission: $p),
            new Champ('SITE_WEB', $g, T::Texte, 'e.siteWeb', permission: $p),
        ];
    }

    /** @return list<Champ> */
    private static function classes(): array
    {
        $g = 'classes';
        $relation = static fn (string $jointures = ''): string => ClasseOuverte::class." x $jointures WHERE x.etablissement = e";

        return [
            new Champ('NIVEAU', $g, T::Multi, 'x.niveau', $relation(), 'niveau', lien: true),
            new Champ('OPTION_NIVEAU', $g, T::Multi, 'x.optionNiveau', $relation(), 'option_niveau', lien: true),
            new Champ('SPECIALITE', $g, T::Multi, 'x.specialite', $relation(), 'specialite', lien: true),
            new Champ('NATURE_SPECIALITE', $g, T::Multi, 'xd.id', $relation('JOIN x.specialite xc JOIN xc.natures xd'), 'nature_technique', lien: true),
            new Champ('FAMILLE_NIVEAU', $g, T::Multi, 'xc.familleNiveau', $relation('JOIN x.niveau xc'), 'famille_niveau', lien: true),
            new Champ('PREMIER_CYCLE', $g, T::Booleen, 'EXISTS (SELECT x.id FROM '.$relation('JOIN x.niveau xc').' AND xc.cycleNumero = 1)'),
            new Champ('SECOND_CYCLE', $g, T::Booleen, 'EXISTS (SELECT x.id FROM '.$relation('JOIN x.niveau xc').' AND xc.cycleNumero = 2)'),
            new Champ('NOMBRE_CLASSES', $g, T::Nombre, '(SELECT COUNT(x.id) FROM '.$relation().')', renseigne: '1 = 1', operateurs: self::NOMBRE_CONNU),
        ];
    }

    /** @return list<Champ> */
    private static function site(): array
    {
        return [
            // RG-110 : « atelier de couture ».
            new Champ('ATELIER_SPECIALITE', 'equipements', T::Multi, 'x.specialite', EtablissementLocal::class." x JOIN x.typeLocal xt WHERE x.etablissement = e AND x.nombre > 0 AND xt.code = '".TypeLocal::ATELIER."'", 'specialite', lien: true),
            // Un champ vide ne dit pas qu'il n'y a pas de titre : « non renseigné » (RG-52).
            new Champ('TITRE_FONCIER', 'foncier', T::Booleen, 'e.titrePropriete IS NOT NULL', renseigne: 'e.titrePropriete IS NOT NULL', operateurs: [Operateur::Oui, Operateur::Vide]),
            new Champ('SUPERFICIE_M2', 'foncier', T::Nombre, 'e.superficieM2'),
        ];
    }

    /** @return list<Champ> */
    private static function medias(): array
    {
        $g = 'medias';
        $p = Permission::DonneesPersonnellesVoir;
        $photo = static fn (string $categorie): string => 'EXISTS (SELECT x.id FROM '.self::MEDIAS." AND xc.code = '$categorie' AND x.statut <> 'REJETE')";

        return [
            new Champ('LOGO', $g, T::Booleen, $photo(CategorieMedia::LOGO)),
            new Champ('COUVERTURE', $g, T::Booleen, $photo(CategorieMedia::COUVERTURE)),
            new Champ('NOMBRE_PHOTOS', $g, T::Nombre, '(SELECT COUNT(x.id) FROM '.self::MEDIAS." AND xc.code = '".CategorieMedia::GALERIE."' AND x.statut <> 'REJETE')", renseigne: '1 = 1', operateurs: self::NOMBRE_CONNU),
            new Champ('PHOTOS_A_VALIDER', $g, T::Booleen, 'EXISTS (SELECT x.id FROM '.Media::class." x WHERE x.etablissement = e AND x.statut = 'EN_ATTENTE')"),
            // Réservée comme sur la fiche (docs/12, 28/12/2026) : elle dit s'il y a un chef, un diplôme…
            new Champ('COMPLETUDE', $g, T::Nombre, ExpressionCompletude::pourcentage(), permission: $p, renseigne: '1 = 1', operateurs: self::NOMBRE_CONNU),
            new Champ('CHAMPS_MANQUANTS', $g, T::Multi, '', liste: 'completude', permission: $p, cas: ExpressionCompletude::manquants()),
        ];
    }

    /** @return list<Champ> */
    private static function tracabilite(): array
    {
        $g = 'tracabilite';
        $sansActe = static fn (string $type): string => 'NOT EXISTS (SELECT x.id FROM '.self::acte($type).')';

        return [
            new Champ('CREE_PAR', $g, T::Texte, "CONCAT(COALESCE(x.prenom, ''), ' ', x.nom)", Utilisateur::class.' x WHERE x = e.creePar', permission: Permission::DonneesPersonnellesVoir, renseigne: 'x.id IS NOT NULL'),
            new Champ('CREE_LE', $g, T::Date, 'e.creeLe', horodate: true),
            new Champ('MODIFIE_LE', $g, T::Date, 'e.modifieLe', horodate: true),
            // Mêmes éléments que la mention « à compléter » de l'import (docs/08 §3).
            new Champ('A_COMPLETER', $g, T::Booleen, implode(' OR ', [
                'e.arrondissement IS NULL', 'e.sousSysteme IS NULL', 'e.cycle IS NULL', 'e.modeFonctionnement IS NULL', 'e.regime IS NULL',
                $sansActe(Acte::CREATION), $sansActe(Acte::OUVERTURE),
                // Un établissement public n'a pas de fondateur (RG-35).
                '(EXISTS (SELECT x.id FROM '.Ordre::class." x WHERE x = e.ordre AND x.secteur = '".Secteur::Prive->value."') AND NOT EXISTS (SELECT x.id FROM ".self::FONDATEUR.'))',
                '(EXISTS (SELECT x.id FROM '.TypeEnseignement::class.' x WHERE x = e.typeEnseignement AND x.necessiteNatures = TRUE) AND e.natures IS EMPTY)',
            ])),
            new Champ('DOUBLON_SUSPECTE', $g, T::Booleen, 'EXISTS (SELECT x.id FROM '.Etablissement::class.' x WHERE x.nom = e.nom AND x.arrondissement = e.arrondissement AND x.id <> e.id AND '.self::PERIMETRE.')'),
        ];
    }
}
