# 06 — Le matricule : spécification et algorithme

Source : document « Répertoire national des établissements d'enseignement secondaire — Code d'immatriculation » (scans), spécimen d'attestation, hypothèses validées avec le demandeur.

## 1. Structure
Le matricule est la concaténation de **8 blocs** :

| # | Bloc | Longueur | Source | Exemple |
|---|---|---|---|---|
| 1 | Localisation géo-administrative | 3 | `arrondissement.code_matricule` (région chiffre + département lettre + arrondissement lettre) | `7IH` (Douala III) |
| 2 | Ordre | 1 | `ordre.code_matricule` (1 public, 2 privé) | `2` |
| 3 | Type d'enseignement | 1 ou 2 | `regle_code_type.code_matricule` | `GS` |
| 4 | Sous-système | 1 | `sous_systeme.code_matricule` (F, A, B) | `F` |
| 5 | Mode de fonctionnement | 1 | `mode_fonctionnement.code_matricule` (D, E) | `D` |
| 6 | Cycles | 2 | `cycle.code_matricule` (10, 01, 11) | `10` |
| 7 | Numéro d'ordre | 4 | séquence nationale, 0001 à 9999 | `4526` |
| 8 | Année d'ouverture | 3 | siècle + année sur 2 chiffres | `126` (2026) |

Spécimen : `7IH` `2` `GS` `F` `D` `10` `4526` `126` → **`7IH2GSFD104526126`** (17 caractères).

> Le document source annonce « 19 caractères », alors que les blocs en totalisent 16 (type sur 1 caractère) ou 17. Le champ est dimensionné à **20 caractères** ; la longueur n'est pas figée en dur. Une longueur générée > 20 est une erreur de configuration (E06).

## 2. Codage de l'année d'ouverture
`premier chiffre = (siècle) − 19` ; les deux derniers = année sur 2 chiffres.
`1974 → 074`, `1999 → 099`, `2010 → 110`, `2026 → 126`, `2101 → 201`.
Formule : `str(intdiv(annee, 100) - 19) . sprintf('%02d', annee % 100)`.
**Année utilisée** : par défaut, l'année de la **date de l'arrêté d'ouverture** ; le validateur peut la corriger (« année d'ouverture effective ») avant génération. `[À CONFIRMER]` (pour Alpha Academy, l'arrêté est du 10/12/2026 et l'ouverture effective de l'année scolaire 2026/2027).

## 3. Codes du type d'enseignement
Table `regle_code_type`, clé (`type_enseignement`, `signature_natures`) :
`GENERAL → GS` ; `TECHNIQUE` + {COMMERCIAL → TC, INDUSTRIEL → TI, COMMERCIAL+INDUSTRIEL → TE, PROFESSIONNEL → TP, AGRICOLE → TA} ; `NORMAL → TN` (ENIEG et ENIET) ; `POLYVALENT → W`.
La **signature** est la liste des codes de natures, triés alphabétiquement et joints par `+` (ex. `COMMERCIAL+INDUSTRIEL`). Une combinaison sans règle (ex. `AGRICOLE+INDUSTRIEL`) **bloque** la génération (RG-14) jusqu'à ce que le super-administrateur ajoute la règle et son code. Les codes sont **librement modifiables** par le super-administrateur (aucune liste figée dans le code).

## 4. Génération (une seule fois)
```
genererMatricule(etablissement, utilisateur):
  DANS UNE TRANSACTION (niveau d'isolation par défaut + verrous explicites):
    1. Vérifier : statut_dossier = A_VALIDER ; etablissement.matricule IS NULL      (sinon E04)
    1 bis. Vérifier sequence_matricule.initialisee = vrai                           (sinon E07)
    2. Vérifier RG-01 (actes, champs obligatoires, pièces)
    3. Lire les codes courants :
         loc   = arrondissement.code_matricule            (sinon E02)
         ordre = ordre.code_matricule
         type  = regle_code_type(type, signature(natures)) (sinon E01)
         ss    = sous_systeme.code_matricule
         mode  = mode_fonctionnement.code_matricule
         cyc   = cycle.code_matricule
         annee = codeAnnee(dossier.annee_ouverture_proposee)
       Si un code manque -> annuler, RIEN n'est consommé
    4. SELECT derniere_valeur FROM sequence_matricule WHERE id=1 FOR UPDATE
       n = derniere_valeur + 1 ; si n > 9999 -> erreur E03 ;
       si un établissement a déjà numero_ordre = n -> erreur E08 (séquence incohérente, alerte)
    5. matricule = loc.ordre.type.ss.mode.cyc.str_pad(n,4,'0').annee
       Vérifier longueur <= 20 (E06) et unicité (contrainte UNIQUE en filet)
    6. UPDATE sequence_matricule SET derniere_valeur = n
    7. Écrire sur l'établissement : matricule, numero_ordre=n, annee_ouverture_matricule,
         matricule_instantane = JSON des composantes (codes ET libellés au moment T),
         codification_version_id = version courante, numero_rn = n, date_rn = aujourd'hui
    8. Passer le dossier à VALIDE ; journaliser ; notifier (l'établissement crée lui-même son compte, RG-120)
  FIN TRANSACTION
```
Points d'attention :
- **Verrou** sur la ligne de `sequence_matricule` : deux validations simultanées produisent deux numéros consécutifs (E05).
- Si la transaction échoue, la séquence n'avance pas (pas de trous).
- **Jamais d'auto-incrément** ni de « max(numero)+1 » hors verrou.

### Instantané (`matricule_instantane`)
```json
{"region":{"code":"…","code_matricule":"7"},"departement":{"code":"…","code_matricule":"7I"},
 "arrondissement":{"code":"…","code_matricule":"7IH","libelle_fr":"Douala III"},"ordre":{"code":"PRIVE_LAIC","code_matricule":"2"},
 "type":{"code":"GENERAL","code_matricule":"GS","natures":[]},"sous_systeme":{"code_matricule":"F"},
 "mode":{"code_matricule":"D"},"cycles":{"code_matricule":"10"},"numero_ordre":4526,
 "annee":{"annee":2026,"code":"126"},"genere_le":"2026-12-09T10:00:00Z","version_codification":12}
```

## 4 bis. Versionnement de la codification
- Chaque modification d'une colonne `code_matricule` (ou d'une règle de code du type) crée une ligne `codification_version` (numéro croissant, auteur, commentaire) et une entrée d'audit (ancienne et nouvelle valeur).
- Chaque matricule mémorise la version utilisée.
- L'écran d'édition d'un code affiche : « N établissements immatriculés ont utilisé l'ancienne valeur ; leurs matricules ne changent pas ».
- Validation à la saisie : caractères autorisés (majuscules/chiffres), longueur du bloc, unicité du code dans sa table.

## 4 ter. Capacité de la séquence
Le numéro d'ordre est sur **4 chiffres** : capacité **9 999** pour tout le pays. Le spécimen (4526 en 2026) laisse penser qu'une part importante est déjà consommée `[À VÉRIFIER à l'import]`. Mesures : alerte à `sequence.seuil_alerte` (défaut 9 000) vers le super-administrateur ; refus à 9 999 (E03). Étendre le numéro à 5 chiffres **changerait le format historique** : décision à prendre par le ministère (voir `12`, question 17). Ne pas anticiper cette évolution dans le code sans validation.

## 4 quater. Mise en service : initialiser la séquence **avant** toute validation
La séquence est **non initialisée** à l'installation (`initialisee = faux`) : la génération est refusée (E07) tant qu'elle ne l'a pas été. Ordre obligatoire en production : **1)** déployer ; **2)** importer les établissements existants, ce qui initialise la séquence à leur plus grand numéro d'ordre (US-054) — ou, sans données héritées, l'initialiser manuellement (US-017) ; **3)** ouvrir la validation des dossiers aux utilisateurs. Une initialisation ne peut que **relever** la valeur. En plus, `numero_ordre` est **unique** en base : si le numéro calculé existe déjà, la génération s'arrête (E08) et alerte le super-administrateur au lieu de produire un doublon.

## 5. Immuabilité
- Applicative : aucune mise à jour du matricule, du numéro d'ordre, de l'instantané ni de la version après génération (le champ n'est pas exposé en écriture ; un test le vérifie).
- Base de données : triggers (`04`, §6).
- Seule exception : procédure **correction exceptionnelle** du super-administrateur (motif obligatoire, historique conservé). Il désigne les blocs **faux dès l'attribution** ; eux seuls sont recalculés d'après la fiche corrigée. Les autres gardent leur code de l'instantané, même si la fiche ou les codes ont changé depuis (RG-10, RG-11).
- **Attestation signée déposée** : aucune correction n'est plus possible, ni par recalcul, ni par ressaisie d'un matricule importé (RG-10). Le code et la base (triggers) le garantissent ; annuler l'attestation n'y change rien.
- **Matricule importé** mal recopié : le document fait foi, pas la fiche. Le super-administrateur **ressaisit** le matricule du document (motif obligatoire, historique conservé) ; le numéro d'ordre suit le matricule saisi. Un matricule généré par la plateforme n'est jamais ressaisi (`12`, 28/12/2026).
- L'extension, le changement de statut, de nom, de direction ou de sous-système **ne modifient pas** le matricule.

## 6. Décodage (import et vérification)
Pour interpréter un matricule existant :
```
loc    = matricule[0:3]                      -> arrondissement
ordre  = matricule[3]
tail   = matricule[-11:]                     -> ss(1) + mode(1) + cycles(2) + numero(4) + annee(3)
type   = matricule[4 : len-11]               -> 1 ou 2 caractères
ss, mode, cycles, numero, annee = tail[0], tail[1], tail[2:4], tail[4:8], tail[8:11]
```
Chaque bloc est rapproché du référentiel. Résultat par matricule : **conforme** (tous les blocs reconnus) ou **non conforme** (liste des blocs non reconnus) ; dans tous les cas le matricule est **conservé tel quel**. Les composantes décodées alimentent le contrôle de cohérence avec les autres colonnes du fichier (ex. région du matricule ≠ région du fichier → avertissement).

## 7. Jeux de test
Voir `referentiels/tests/matricule_cases.csv` (6 cas valides, vérifiés) et `matricule_erreurs.csv` (8 cas : **7 refus** E01–E04 et E06–E08, et **1 succès sous concurrence** E05 : deux validations simultanées doivent réussir avec deux numéros consécutifs). Tests supplémentaires obligatoires :
- changement du code d'un ordre après génération → matricules existants inchangés ;
- tentative de `UPDATE etablissement SET matricule=...` → rejetée par le trigger ;
- 50 validations concurrentes → 50 matricules distincts, numéros consécutifs ;
- génération **refusée** tant que la séquence n'est pas initialisée (E07) ; refus d'abaisser la séquence ; refus si `numero_ordre` existe déjà (E08) ;
- décodage de chaque matricule de test, aller-retour génération → décodage.
