# 04 — Modèle de données (conceptuel et logique)

Conventions : tables et champs en français `snake_case` sans accents ; `id` entier ; horodatages `cree_le`, `modifie_le` (UTC) et `cree_par_id`, `modifie_par_id` partout où c'est pertinent ; suppression logique (`supprime_le`) pour les entités métier. Types indicatifs (MariaDB). Les `*` marquent les champs obligatoires. Les référentiels suivent tous le **gabarit R** ci-dessous.

## 0. Gabarit R (tous les référentiels)
`id`, `code`* (texte stable, unique, **non modifiable après usage**), `libelle_fr`*, `libelle_en`, `actif`* (défaut vrai), `rang` (ordre d'affichage), `a_verifier` et `note` (donnée douteuse à contrôler), `initial` (livré avec la plateforme : `code` figé et suppression interdite, mais désactivation et libellés modifiables). Un élément **utilisé** ne peut pas être supprimé : il est désactivé. Les colonnes `code_matricule` (quand elles existent) sont modifiables par le super-administrateur ; toute modification crée une **version de codification** (`06`).

## 1. Géographie
- `region` (R + `code_matricule` 1 caractère*, `code_stat_excel`)
- `departement` (R + `region_id`* + `code_matricule` 2 caractères)
- `arrondissement` (R + `departement_id`* + `code_matricule` 3 caractères ; facultatif à la saisie, mais son absence bloque la génération, E02)
Région et département se **déduisent** de l'arrondissement ; l'établissement ne stocke que `arrondissement_id`.

## 2. Référentiels de gestion
| Table | Colonnes en plus du gabarit R |
|---|---|
| `direction` | — |
| `ordre` | `secteur`* (`PUBLIC`/`PRIVE`), `code_matricule`* (1 caractère) |
| `type_enseignement` | `direction_id`*, `necessite_natures` (bool), `necessite_branche` (bool) |
| `branche` | `type_enseignement_id`* |
| `sous_systeme` | `code_matricule`* (1) |
| `mode_fonctionnement` | `code_matricule`* (1) |
| `cycle` | `code_matricule`* (2) |
| `regime`, `zone` | `regime.internat` (reçoit des internes) |
| `statut_etablissement` | `defaut_creation`, `selectionnable_creation`, `raison_requise`, `exclu_proximite` (écarté par défaut de la recherche de proximité, RG-109) |
| `raison_non_fonctionnel` | — |
| `nature_technique` | — |
| `regle_code_type` | `type_enseignement_id`*, `signature_natures` (natures triées, jointes par `+`, vide = règle générale du type, quelles que soient les natures, utilisée à défaut de combinaison exacte ; cas du polyvalent), `code_matricule`* (1 à 2 car.) ; unique (`type_enseignement_id`, `signature_natures`) |
| `type_acte`, `type_extension` | `type_extension.effet` (code de l'effet automatique : `CYCLES`, `PASSAGE_POLYVALENT`, `NATURES`, `SOUS_SYSTEME`, `AUCUN`) ; `type_acte.obligatoire_immatriculation` |
| `type_piece` | `obligatoire_validation` |
| `categorie_media` | `unique` (une seule image par établissement) |
| `type_local`, `commodite`, `liste_diverse` | `commodite.type_valeur` (`BOOLEEN`/`NOMBRE`/`CHOIX`/`MULTIPLE` : plusieurs éléments de la liste), `commodite.liste`, `commodite.si_commodite_id` (question posée seulement si la réponse à cette autre commodité est « oui »), `commodite.si_internat` (posée seulement si `regime.internat`) ; `liste_diverse.liste` + code (unique dans sa liste) ; `type_local.groupe` |
| `famille_niveau` | gabarit R ; valeurs initiales GENERAL, TECHNIQUE, NORMAL |
| `type_enseignement_famille` | `type_enseignement_id`*, `famille_niveau_id`* (général → général ; technique → technique ; **polyvalent → général + technique** ; normal → normal) |
| `niveau` | `famille_niveau_id`* (FK), `sous_systeme_id` (**nullable** : NULL = tous les sous-systèmes, cas du normal), `cycle_numero` (nullable), `rang`. Niveaux du normal : proposés 1ère à 3ème année, administrables |
| `delegation_referentiel` | `direction_id`*, `famille_niveau_id`*, `actif` : une direction peut gérer les niveaux, options et spécialités de **cette famille** (jamais les codes du matricule, les rôles ni la géographie) ; par défaut : DEN → NORMAL |
| `option_niveau` | R + `niveau_id` (nullable) **ou** `famille_niveau_id` (option applicable à **tous** les niveaux de la famille, pratique pour le normal) ; séries/options du général (A4 All, C, D, TI, Bilingue, Arts…) et options de formation du normal (à renseigner par la DEN) |
| `specialite` | `acronyme_fr`, `acronyme_en`, `famille_excel` ; **M2M `specialite_nature`** (une spécialité appartient à une ou plusieurs natures) |
| `codification_version` | `numero`*, `commentaire`, `cree_le`, `cree_par_id` |
| `sequence_matricule` | une seule ligne : `derniere_valeur` (0 à 9999), `initialisee` (bool, **faux à l'installation**), `initialisee_par_id`, `initialisee_le`, `origine` (`IMPORT`/`MANUELLE`), `motif` ; la valeur ne peut qu'augmenter. Tant que `initialisee` est faux, la génération du matricule est refusée (E07) |

## 3. Utilisateurs et sécurité
- `utilisateur` : `email`* (unique), `nom`*, `prenom`, `telephone`, `mot_de_passe` (hash), `role`* (enum : SUPER_ADMIN, DIRECTEUR, RESPONSABLE, AGENT, CONSULTATION, ETABLISSEMENT), `peut_deleguer` (bool), `peut_gerer_referentiels` (bool : habilite à gérer les référentiels de la famille déléguée à sa direction), `actif`, `etablissement_id` (si ETABLISSEMENT ; **un seul compte principal par établissement**), `identite_verifiee_mode` (`AUTO`/`MANUEL`), `identite_verifiee_le`, `conditions_version` et `conditions_acceptees_le` (conditions d'utilisation acceptées), `suspendu_manuellement` (bool), `motif_suspension`, `cree_par_id`, `derniere_connexion_le`, `mot_de_passe_provisoire_expire_le` (rempli : mot de passe à changer), `email_verifie_le` (compte établissement), `version_session` (augmente pour couper les sessions).
- `perimetre_utilisateur` : `utilisateur_id`*, `direction_id` (NULL si `global_lecture`), `secteur` (`PUBLIC`/`PRIVE`/NULL), `branche_id` (NULL = toutes), `global_lecture` (bool).
- `demande_compte_etablissement` : `etablissement_id`, `matricule_saisi`, `nom_saisi`, `chef_saisi`, `reference_ouverture_saisie`, `demandeur_nom`, `demandeur_prenom`, `demandeur_email`, `demandeur_telephone`, `langue`, le justificatif (`fichier`, `nom_original`, `taille`, `mime`, `empreinte` ; ce n'est pas une `piece_jointe`), `statut` (`EN_ATTENTE`/`APPROUVEE`/`REJETEE`/`EXPIREE`), `traite_par_id`, `traite_le`, `motif`, `ip`, `cree_le`. Le jeton d'activation, haché, est dans la même table que ceux de réinitialisation.
- `code_verification_inscription` : `etablissement_id`, `canal` (`EMAIL`/`SMS`), `destinataire_masque`, `code_hash`, `expire_le`, `essais`, `utilise_le`, `cree_le`.
- `tentative_inscription` : `matricule_saisi`, `ip`, `resultat` (`OK`/`ECHEC_IDENTIFICATION`/`ECHEC_CODE`/`INELIGIBLE`/`LIMITE`/`DEMANDE_MANUELLE`), `cause` (ce qui ne concordait pas), `cree_le` (la cause exacte n'est jamais montrée à l'utilisateur, seulement journalisée).
- Paramètres de configuration : `inscription.*` et `compte_etablissement.reactivation_auto` (`14` §9).
- `journal_audit` : `utilisateur_id`, `action`, `entite`, `entite_id`, `avant` (JSON), `apres` (JSON), `ip`, `origine` (`import:<lot>:<ligne>`, vide hors import), `cree_le`. Alimenté automatiquement (écouteur Doctrine) ; **non modifiable**.

## 4. Établissement
### `etablissement`
| Champ | Notes |
|---|---|
| `nom`* | |
| `ordre_id`* | détermine le secteur |
| `type_enseignement_id`* | déduit de la direction à la création |
| `branche_id` | obligatoire si type = normal |
| `sous_systeme_id`* | |
| `cycle_id`* | |
| `mode_fonctionnement_id`* | |
| `regime_id`* | |
| `direction_creation_id`* | jamais modifiée |
| `direction_courante_id`* | change lors du passage au polyvalent |
| `arrondissement_id`* | |
| `zone_id` | urbaine/rurale |
| `ville`, `chefferie` | remplacent « quartier » et « commune » ; libellé d'aide : « chefferie de 3e degré ou quartier » |
| `adresse`, `telephone`, `email`, `site_web` | contacts de l'établissement |
| `devise` | devise (« motto ») ; facultative, jamais exigée ; remplie par l'établissement ; visible de tous ceux qui voient la fiche |
| `titre_propriete` (texte : référence du titre), `superficie_m2` | rubrique 4 de la demande ; **uniques sources** de ces deux informations (pas de commodité en double) ; « titre foncier présent » = `titre_propriete` renseigné |
| `statut_id`*, `statut_depuis`*, `raison_non_fonctionnel_id`, `raison_autre` | défaut « ouvert et fonctionnel » |
| `matricule` | **unique, NULL tant que non immatriculé** (VARCHAR 20) |
| `numero_ordre` | entier 1..9999, unique, NULL avant génération (ou si importé non conforme) |
| `annee_ouverture_matricule` | année utilisée pour le bloc « année d'ouverture » |
| `matricule_instantane` | JSON des composantes (voir `06`) |
| `codification_version_id` | version utilisée à la génération |
| `matricule_importe` (bool), `matricule_conforme` (bool) | pour les matricules hérités ; `matricule_conforme` est vide sans matricule |
| `numero_rn`, `date_rn` | « RN n° … du … » de l'attestation |
| `statut_dossier`* | **miroir en lecture seule** de `dossier_immatriculation.statut` (copié par le workflow dans la même transaction) : `BROUILLON`, `INCOMPLET`, `A_VALIDER`, `VALIDE`, `REJETE` (`07`). Indexé pour les filtres. Un établissement importé reçoit un dossier `VALIDE` (source `IMPORT`) |
| `latitude_courante`, `longitude_courante` | copie dénormalisée de la position **validée** courante (DECIMAL(9,6), indexées) ; sert aux requêtes de rayon et à la carte |
| `completude_profil` (calculé à la lecture, sans colonne) | pourcentage, pour l'indicateur et les rappels |
| `supprime_le` | suppression logique ; **interdite** si un matricule existe |

Contraintes : unicité du `matricule` ; unicité de (`nom` normalisé, `arrondissement_id`) en **avertissement** (doublons possibles de noms) ; triggers d'immuabilité (`06`).

### Natures techniques
`etablissement_nature` (`etablissement_id`, `nature_technique_id`) — obligatoire (au moins une) si le type exige des natures (technique, polyvalent).

### `acte`
`etablissement_id`*, `type_acte_id`*, `type_extension_id` (si extension), `reference`*, `date_acte`*, `objet` (texte libre), `piece_jointe_id`, `applique` (bool : effets automatiques appliqués), `applique_par_id`, `applique_le`, `direction_saisie_id` (direction qui a saisi l'acte : DESTP pour le passage au polyvalent). Ce que l'extension apporte : `cycle_id`, `sous_systeme_id`, natures (`acte_nature` : `acte_id`*, `nature_technique_id`*). `saisi_par_id` : dernière personne à avoir changé l'acte (séparation des tâches). `etat_avant`, `etat_apres` (JSON : type, direction, sous-système, cycle, natures, avec leurs libellés) : état de l'établissement avant et après l'application. Un acte d'extension appliqué n'est plus modifiable. Contrainte : exactement **un** acte de création et **un** d'ouverture par établissement ; extensions multiples. Pour l'immatriculation, création et ouverture (référence + date) sont **obligatoires** ; l'extension peut être absente.

### `fondateur` (établissement privé ; un fondateur courant par établissement ; historique dans l'audit)
`etablissement_id`*, `type_personne`* (`PHYSIQUE`/`MORALE`), `nom` (personne physique) ou `raison_sociale` (personne morale), `representant_legal` (personne morale, facultatif), `sexe` (personne physique), `profession`, `telephone`, `email`, `adresse`. Pour une personne morale, téléphone et email sont **ceux du groupe**.

### `chef_etablissement` (historisé)
`etablissement_id`*, `nom`*, `telephone`, `email`, `date_prise_fonction`*. Le **chef en cours** est celui dont la `date_prise_fonction` est la plus récente (≤ aujourd'hui). Ajouter un nouveau chef ne supprime pas l'ancien.

### `position_gps` (historisée)
`etablissement_id`*, `latitude`*, `longitude`*, `source`* (`ETABLISSEMENT`/`AGENT`/`IMPORT`), `statut`* (`EN_ATTENTE`/`VALIDEE`/`REJETEE`), `propose_par_id`, `valide_par_id`, `valide_le`, `motif_rejet`. Position **courante** = dernière `VALIDEE`. Saisie par coordonnées ou par pointage sur carte. Une position saisie par un agent habilité peut être validée immédiatement.

### `media`
`etablissement_id`*, `categorie_media_id`*, `fichier` (chemin hors dossier public), `miniature`, `legende`, `statut`* (`EN_ATTENTE`/`VALIDE`/`REJETE`), `valide_par_id`, `valide_le`, `motif_rejet`, `auteur_prevenu`* (faux : validation à annoncer), `taille`, `mime`. Seuls les médias `VALIDE` sont diffusables hors du personnel habilité.

### `piece_jointe`
`etablissement_id`*, `type_piece_id`*, `fichier`, `nom_original`, `taille`, `mime`, `empreinte` (SHA-256), `cree_par_id`. Stockage hors dossier public ; accès contrôlé par voter.

### Profil
- `classe_ouverte` : `etablissement_id`*, `niveau_id`*, `option_niveau_id` (général), `specialite_id` (technique). Contraintes : exactement un des deux (option/spécialité) ou aucun (niveau « standard » du général) ; niveau compatible avec le **type** et le **sous-système** de l'établissement (un bilingue voit les niveaux FR **et** EN ; un polyvalent voit général **et** technique) ; **spécialité autorisée uniquement si elle appartient à l'une des natures de l'établissement** (RG-42). Unique (`etablissement_id`, `niveau_id`, `option_niveau_id`, `specialite_id`).
- `etablissement_commodite` : `etablissement_id`*, `commodite_id`*, `valeur_bool`, `valeur_nombre`, `valeur_choix`* (code de `liste_diverse` ; vide pour les autres types), `valeur_precision` (choix « Autres (à préciser) », code `AUTRE`). Une ligne par réponse ; pour une commodité `MULTIPLE`, une ligne par élément choisi. Sans ligne : non renseigné. Unique (`etablissement_id`, `commodite_id`, `valeur_choix`).
- `etablissement_local` : `etablissement_id`*, `type_local_id`*, `specialite_id` (facultatif : pour un **atelier**, la spécialité qu'il sert, ex. couture ; un atelier n'existe que pour un type d'enseignement qui demande des natures techniques), `nombre` (présence et quantité ; **l'état et les matériaux relèvent de la saisie annuelle**, hors module 1). Unique (`etablissement_id`, `type_local_id`, `specialite_id`).

### Historiques
- `statut_historique` : changements de statut datés.
- `transfert_direction` : `etablissement_id`*, `de_direction_id`*, `vers_direction_id`*, `acte_id`* (unique), `initie_par_id`* (qui a saisi l'acte), `date_transfert`*. Écrit à l'application, jamais modifié.

## 5. Dossier, attestation, import, notifications
- `dossier_immatriculation` : `etablissement_id`*, `statut`* (**source de vérité** du workflow), `source` (`SAISIE`/`IMPORT`), `soumis_par_id`, `soumis_le`, `valide_par_id`, `valide_le`, `motif_rejet`, `commentaire_interne`, `annee_ouverture_proposee`. (Un seul dossier par établissement au module 1 : `etablissement_id` unique.)
- `unite_organisationnelle` : arbre direction → sous-direction → service ; `libelle_fr`, `libelle_en`, `sigle` (ex. SDSGEPESG, SFS), `secteur` (pour une sous-direction), utilisée pour l'en-tête et le numéro de l'attestation. L'utilisateur est rattaché à une unité (`utilisateur.unite_id`).
- `gabarit_attestation` : `direction_id`*, `secteur`*, `version`*, `actif`, `fichier_docx`*, `nom_original`, `empreinte` (SHA-256), `cree_par_id`, `cree_le`. Unique (`direction_id`, `secteur`, `version`) ; un nouveau dépôt désactive le précédent, qui est conservé.
- `attestation` : `etablissement_id`*, `statut` (`GENEREE`/`SIGNEE`/`REMISE`/`ANNULEE`), `numero_attestation` (texte libre, **modifiable** avant signature), `date_attestation`, `ville_emission`, `unite_id` (unité de l'en-tête), `piece_signee_id` (scan, dans `piece_jointe`), `remise_le`, `remise_a`, `motif_annulation`, `annulee_par_id`, `annulee_le`, `jeton_verification` (aléatoire, unique, pour le QR).
- `attestation_version` : un document généré, jamais modifié ; `attestation_id`*, `numero`* (unique dans l'attestation), `fichier_docx`*, `nom`, `empreinte` (SHA-256), `gabarit_id` (vide : gabarit provisoire), `genere_par_id`, `genere_le`, et ce qui a été **imprimé** : `numero_attestation`, `date_attestation`, `matricule`, `donnees` (JSON des données de l'établissement, comparées au répertoire par la page de vérification).
- `import_lot` (`fichier`, `nom_original`, `empreinte`, `version_modele`, `correspondance` JSON (colonne du fichier → champ), `statut`, `simulation`, `nombre_lignes`, `position` (dernière ligne traitée, pour la reprise), `compteurs` JSON, `cree_par_id`, `cree_le`) et `import_ligne` (`lot_id`, `numero_ligne`, `donnees` JSON, `matricule`, `resultat`, `erreurs` JSON, `avertissements` JSON, `creer_quand_meme`, `etablissement_id`).
- `alias_import` : `liste`*, `alias_normalise`* (unique dans sa liste), `cible_code`* (code de l'élément désigné), `note`.
- `notification` : `destinataire_utilisateur_id`* (une ligne par destinataire résolu), `type`* (ex. `RAPPEL_PHOTOS`, `GPS_A_VALIDER`, `DOSSIER_A_VALIDER`, `DOSSIER_RENVOYE`, `MEDIA_VALIDE`), `cle_message`* et `parametres` (JSON ; rendu dans la langue du destinataire), `lien` (écran de l'application), `entite_type`, `entite_id`, `lu_le`, `courriel_envoye_le`, `courriel_tentatives`, `courriel_erreur`, `cree_le`.
- `preference_notification` : `utilisateur_id`, `type`, `canal` (`APPLICATION`/`COURRIEL`), `actif` (tous actifs par défaut).

## 5 bis. Consultation, filtres, exports, proximité (`13`)
- `champ_filtrable` : `code`*, `libelle_fr`*, `libelle_en`, `groupe`*, `type`* (TEXTE, LISTE, MULTI, BOOLEEN, NOMBRE, DATE, GEO), `source`* (`fixe`, `commodite:CODE` ou `type_local:CODE` ; spécialités, niveaux et options sont les valeurs de filtres fixes), `operateurs` (JSON), `permission_requise`, `actif`. Synchronisé automatiquement avec les référentiels.
- `filtre_enregistre` : `utilisateur_id`*, `nom`*, `definition` (arbre JSON), `portee` (`PRIVE`/`PERIMETRE`/`DIRECTION`), `cree_le`.
- `preference_colonnes` : `utilisateur_id`, `vue`, `colonnes` (JSON).
- `export_demande` : `utilisateur_id`, `format`, `filtres` (JSON), `colonnes` (JSON), `nombre_lignes`, `statut` (`EN_COURS`/`PRET`/`ERREUR`/`EXPIRE`), `fichier`, `expire_le`.
- `verification_proximite` : `dossier_id`*, `utilisateur_id`*, `type_centre` (toujours `ETABLISSEMENT` ici), `latitude_centre`, `longitude_centre` (position exacte de l'établissement du dossier ; le journal d'audit de la recherche, lui, l'arrondit à 3 décimales), `rayon_m`*, `resultats` (JSON des champs **minimaux** : id, nom, matricule, type, ordre, secteur, sous_systeme, statut, latitude, longitude, distance ; « hors périmètre » n'est pas stocké, il est recalculé pour chaque lecteur), `nombre_trouves`, `sans_position` (JSON : nombres d'établissements sans position dans l'arrondissement et le département), `commentaire`, `cree_le`. Une nouvelle vérification s'ajoute, sans remplacer l'ancienne.
- Paramètres de configuration : `proximite.rayon_defaut_km` (1), `proximite.rayon_max_km` (50), `proximite.obligatoire_avant_soumission` (faux), `proximite.limite_debit_par_minute` (60), `export.limite_synchrone` (5000), `export.validite_heures` (48).

## 6. Immuabilité du matricule en base (obligatoire)
```sql
DELIMITER //
CREATE TRIGGER etablissement_matricule_immuable
BEFORE UPDATE ON etablissement FOR EACH ROW
BEGIN
  -- BINARY : la comparaison ordinaire ignore les majuscules et les espaces de fin.
  IF OLD.matricule IS NOT NULL AND
     (NOT (BINARY NEW.matricule <=> BINARY OLD.matricule)
      OR NOT (NEW.numero_ordre <=> OLD.numero_ordre)
      OR NOT (NEW.annee_ouverture_matricule <=> OLD.annee_ouverture_matricule)
      OR NOT (NEW.matricule_instantane <=> OLD.matricule_instantane)
      OR NOT (NEW.codification_version_id <=> OLD.codification_version_id))
     AND (NOT (NEW.numero_ordre <=> OLD.numero_ordre)
      OR NOT EXISTS (
        SELECT 1 FROM matricule_historique h
        WHERE h.id = (SELECT MAX(d.id) FROM matricule_historique d WHERE d.etablissement_id = OLD.id)
          AND BINARY h.ancien_matricule = BINARY OLD.matricule
          AND BINARY h.nouveau_matricule = BINARY NEW.matricule)) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Le matricule est immuable';
  END IF;
END//
CREATE TRIGGER etablissement_matricule_non_supprimable
BEFORE DELETE ON etablissement FOR EACH ROW
BEGIN
  IF OLD.matricule IS NOT NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un établissement immatriculé ne peut pas être supprimé';
  END IF;
END//
DELIMITER ;
```
La « correction exceptionnelle » du super-administrateur (`matricule.correction_exceptionnelle`) passe par une procédure dédiée, qui exige un motif, journalise avant/après et inscrit d'abord la correction dans `matricule_historique` (`etablissement_id`, `ancien_matricule`, `nouveau_matricule`, `motif`, `cree_par_id`, `cree_le`), table que des triggers rendent elle-même non modifiable. Le trigger d'immuabilité reste **toujours actif** : il n'accepte un nouveau matricule que si la dernière ligne de l'historique annonce exactement ce changement, à numéro d'ordre égal (`12`, 27/12/2026).

Depuis le jalon 5 (`12`, 28/12/2026), le trigger protège aussi `matricule_importe` et `matricule_conforme`, et admet une seule autre écriture : un matricule **importé non conforme** (`matricule_importe` = 1, `matricule_conforme` = 0, `numero_ordre` vide), devenu lisible, reçoit une fois son numéro d'ordre, son année et son instantané ; le matricule lui-même doit rester identique. Une correction inscrite dans l'historique peut en outre changer le numéro d'ordre et la conformité d'un matricule **importé**, jamais d'un matricule généré. Texte exact : migration `Version20261228110000`.

## 7. Index recommandés
`etablissement` : (`direction_courante_id`, `ordre_id`, `branche_id`), (`arrondissement_id`), (`statut_dossier`), `matricule` (unique), (`nom`), (`latitude_courante`, `longitude_courante`) ; `journal_audit` : (`entite`, `entite_id`), (`cree_le`) ; `classe_ouverte` : (`etablissement_id`).
