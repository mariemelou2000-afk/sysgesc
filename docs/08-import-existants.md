# 08 — Import des établissements existants

## 1. Objectif
Charger les établissements déjà immatriculés (fichier Excel) **avec leur matricule**, sans en générer de nouveau, sans doublon, avec un rapport exploitable.

## 2. Qui et où
Les utilisateurs disposant de la permission `import.lancer` : le **super-administrateur** (tout le pays) et, par défaut, les **directeurs et responsables** pour **leur périmètre uniquement** (permission retirable par configuration). Assistant en 5 étapes : **télécharger le modèle** → renseigner puis envoyer le fichier → **simulation** → rapport → exécution.
- Une ligne hors du périmètre de l'utilisateur (autre direction, autre secteur) est **refusée** (erreur de ligne).
- L'**initialisation de la séquence** du numéro d'ordre (étape 7 du traitement) reste réservée au super-administrateur.
- Chaque ligne est affectée à une direction (colonne du fichier, ou déduite du type) ; ensuite, chaque utilisateur ne voit que les établissements de son périmètre.

## 3. Fichier attendu
Un fichier Excel (.xlsx), une ligne par établissement, **toutes les informations de la fiche**, établi **à partir du modèle téléchargé sur la plateforme** (voir §3 bis ; le CSV reste accepté pour les utilisateurs avancés). Colonnes (en-têtes FR et EN, rapprochées par l'assistant) :

| Groupe | Colonnes |
|---|---|
| Identité | `matricule`*, `nom`*, `ordre`*, `type_enseignement`*, `branche` (normal), `natures_techniques` (séparées par `;`) |
| Profil | `sous_systeme`*, `cycles`*, `mode_fonctionnement`*, `regime` |
| Actes | `ref_creation`*, `date_creation`*, `ref_ouverture`*, `date_ouverture`*, `ref_transformation`, `date_transformation` |
| Localisation | `region`, `departement`, `arrondissement`*, `zone`, `ville`, `chefferie`, `adresse`, `latitude`, `longitude` |
| Contacts | `telephone`, `email`, `site_web` |
| Statut | `statut`, `date_statut`, `raison_non_fonctionnel` |
| Fondateur | `fondateur_type` (physique/morale), `fondateur_nom`, `fondateur_telephone`, `fondateur_profession`, `fondateur_email`, `fondateur_sexe` |
| Chef | `chef_nom`, `chef_telephone`, `chef_email`, `chef_prise_fonction` |
| Autres | `numero_rn`, `date_rn`, `direction_creation` (polyvalents issus d'une autre direction) |
`*` = attendu. Seuls `matricule`, `nom`, `ordre`, `type_enseignement` et, pour le normal, `branche` sont bloquants s'ils manquent. Les autres données partielles sont tolérées : la fiche est créée et marquée « à compléter ».

## 3 bis. Modèle Excel fourni par la plateforme
Le bouton **« Télécharger le modèle »** figure sur l'écran d'import (et dans l'aide). Les utilisateurs n'ont donc jamais à recevoir le fichier par un autre canal. Le modèle est **généré dynamiquement** à chaque téléchargement (PhpSpreadsheet) à partir des référentiels courants :

| Feuille | Contenu |
|---|---|
| **Instructions** | Mode d'emploi **bilingue FR/EN** (affiché d'abord dans la langue de l'utilisateur) : colonnes obligatoires, formats de date (`JJ/MM/AAAA`), format du matricule, règles de saisie, erreurs fréquentes, version du modèle |
| **Établissements** | En-têtes **bilingues** (« Nom / Name »), obligatoires signalés par `*` et en couleur ; **listes déroulantes** (validation de données Excel) pour toutes les colonnes à liste (ordre, type, sous-système, cycles, mode, régime, statut, nature technique, zone, région, département…) ; ligne d'exemple ; lignes verrouillées pour les en-têtes |
| **Listes** | Valeurs autorisées avec leur code et leurs libellés FR/EN (source des listes déroulantes) |
| **Géographie** | Régions, départements, arrondissements (pour copier-coller et contrôle) |

Règles :
- **Adapté au périmètre** : un directeur de la DESG privé télécharge un modèle dont les listes ne proposent que les types et les ordres de son périmètre.
- **Versionné** : le fichier porte un numéro de version du modèle (feuille masquée). L'import vérifie cette version : une ancienne version est acceptée avec avertissement si les colonnes sont reconnaissables, refusée sinon ou sous la version minimale (`app.import.version_minimale`), avec le message « Téléchargez le nouveau modèle ».
- **Toujours à jour** : un élément ajouté, renommé ou désactivé dans un référentiel apparaît dans le modèle téléchargé ensuite.
- **Colonnes optionnelles** : toute colonne peut être laissée vide hors obligatoires ; les colonnes supplémentaires inconnues sont ignorées avec avertissement.
- Les libellés saisis peuvent être en français **ou** en anglais : le rapprochement accepte les deux langues.

## 4. Traitement d'une ligne
1. **Normaliser** : encodage UTF-8 (réparer les caractères corrompus du type `Ã©`), majuscules, suppression des accents, des tirets, des apostrophes et des espaces multiples.
2. **Rapprocher les listes** (ordre, type, sous-système, cycles, mode, régime, statut, natures) avec les **libellés et codes** des référentiels ; table d'alias administrable pour les graphies variables. Une valeur inconnue = erreur de la ligne, avec la liste des valeurs acceptées.
3. **Rapprocher la géographie** : arrondissement d'abord (avec département/région pour lever les homonymes), puis alias (`referentiels/alias_geographiques.csv`). Région ou département incohérents avec l'arrondissement → avertissement.
4. **Contrôler le matricule** : décoder (`06` §6) et comparer chaque composante aux colonnes (région, ordre, type, sous-système, mode, cycles, année). Écarts → **avertissements** ; format non reconnu → `matricule_conforme = faux`. Dans tous les cas, **le matricule est conservé tel quel**.
5. **Détecter les doublons** : même matricule (mise à jour) ; à défaut même nom normalisé + même arrondissement (signalé, décision de l'administrateur).
6. **Écrire** : établissement (dossier `VALIDE` de source `IMPORT`, `matricule_importe = vrai`), actes, fondateur, chef, position GPS (importée en `VALIDEE` ; option), historique de statut ; `numero_ordre` extrait du matricule si conforme. L'audit enregistre l'import (lot, ligne).
7. **Séquence** : à la fin du **premier** import conforme, positionner `sequence_matricule` à max(numéro d'ordre) et la marquer `initialisee` (RG-13). Afficher la valeur proposée ; le **super-administrateur** confirme. L'import ne peut que **relever** la séquence, jamais l'abaisser.

## 5. Simulation et rapport
La simulation exécute tout **sans écrire**. Le rapport (écran + export Excel) donne : totaux (créés / mis à jour / ignorés / en erreur / avertissements), puis une ligne par établissement avec statut, erreurs, avertissements, matricule décodé. Les lignes en erreur peuvent être corrigées dans le fichier et réimportées (idempotence, RG-60).

## 6. Cas particuliers à traiter
- Matricules hérités de formats plus anciens (longueur ≠ 16/17, lettres inattendues) : conservés, marqués non conformes.
- Matricules en doublon dans le fichier : toutes les lignes concernées en erreur, aucune écrite.
- Établissements polyvalents anciens : direction courante = DESTP ; direction de création = celle du fichier si fournie, sinon DESTP.
- Caractère `I`/`l`/`1` confondu dans le fichier : proposer la correction si le code corrigé existe dans le référentiel.
- Vérification de la codification : si des matricules existants contiennent `1CB…` (Bibemi) ou `1D…` (Mayo-Rey), le rapport l'indique pour décider d'ajuster le référentiel (`referentiels/README.md`).

## 6 bis. Ordre de mise en service en production
1. Déployer l'application (séquence **non initialisée** : aucune validation d'immatriculation n'est possible, erreur E07).
2. Importer les établissements existants (simulation, puis exécution) ; confirmer l'initialisation de la séquence.
3. Contrôler : un matricule généré en recette ne doit jamais coïncider avec un matricule importé.
4. Ouvrir ensuite la validation des dossiers aux utilisateurs.

## 7. Performance
Traitement asynchrone (messenger + cron), par paquets de 200 lignes, avec barre de progression et reprise après interruption. Objectif : 10 000 lignes en moins de 10 minutes.
