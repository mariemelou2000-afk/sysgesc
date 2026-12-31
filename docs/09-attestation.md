# 09 — Attestation d'immatriculation

## 1. Principe
Après validation, le système génère un **document Word (.docx)** préparé pour **impression et signature manuelle du ministre**. Le **numéro** et la **date** restent modifiables avant signature (le numéro dépend de la direction, de la sous-direction et du service qui traite, ex. `…/MINESEC/SG/DESG/SDSGEPESG/SFS`).

## 2. Gabarits
Un gabarit .docx par (direction, secteur), stocké dans `gabarit_attestation`, modifiable par le super-administrateur (téléversement d'un nouveau fichier, versionné). Le gabarit contient des **balises** remplacées à la génération (PhpWord `TemplateProcessor`).

### En-têtes (selon la direction/sous-direction émettrice)
Exemple DESG, établissements privés (spécimen) :
```
REPUBLIQUE DU CAMEROUN / Paix-Travail-Patrie        REPUBLIC OF CAMEROON / Peace-Work-Fatherland
MINISTERE DES ENSEIGNEMENTS SECONDAIRES             MINISTRY OF SECONDARY EDUCATION
SECRETARIAT GENERAL                                  SECRETARIAT GENERAL
DIRECTION DE L'ENSEIGNEMENT SECONDAIRE GENERAL       DEPARTMENT OF GENERAL SECONDARY EDUCATION
SOUS-DIRECTION DU SUIVI DE LA GESTION DES            SUB-DEPARTMENT IN CHARGE OF MONITORING THE
ETABLISSEMENTS PRIVES D'ENSEIGNEMENT SECONDAIRE      MANAGEMENT OF PRIVATE SCHOOLS OF GENERAL
GENERAL                                              SECONDARY EDUCATION
SERVICE DU FICHIER ET DES STATISTIQUES               SERVICE FOR RECORDS AND STATISTICS
```
Les en-têtes sont **alimentés par `unite_organisationnelle`** (direction, sous-direction, service, leurs libellés FR/EN et leurs sigles), donc propres à chaque direction et à chaque sous-direction (public/privé). **Libellés des sous-directions publiques, de la DESTP et de la DEN : à fournir** `[À CONFIRMER]`.

## 3. Balises du gabarit
| Balise | Contenu |
|---|---|
| `${ENTETE_*}` | blocs d'en-tête (voir ci-dessus) |
| `${NUMERO_ATTESTATION}` | numéro proposé : `N°____/MINESEC/SG/{DIRECTION}/{SOUS_DIRECTION}/{SERVICE}` (`MINESEC/SG` est réglable : `app.attestation.prefixe_numero`) ; **laissé modifiable** |
| `${ETAB_NOM}` | nom de l'établissement |
| `${CREATION_REF}`, `${CREATION_DATE}` | arrêté de création |
| `${OUVERTURE_REF}`, `${OUVERTURE_DATE}` | arrêté d'ouverture |
| `${CYCLES_FR}`, `${CYCLES_EN}` ; `${TYPE_ENSEIGNEMENT_FR/EN}` | cycles et type (ex. « 1er cycle — Enseignement général ») |
| `${SOUS_SYSTEME_FR/EN}` | francophone / anglophone / bilingue |
| `${ORDRE_FR/EN}` | laïc, catholique… |
| `${MODE_FR/EN}`, `${REGIME_FR/EN}` | cours du jour/soir ; externat/internat |
| `${VILLE}`, `${CHEFFERIE}`, `${ARRONDISSEMENT}`, `${DEPARTEMENT}`, `${REGION}` | localisation (« Situé à ») |
| `${FONDATEUR}` | nom (personne physique) ou raison sociale ; vide si aucun n'est enregistré, cas normal d'un établissement public (RG-35) |
| `${RN_NUMERO}`, `${RN_DATE}` | « RN 4526 du 09/12/2026 » |
| `${MATRICULE_C01}` … `${MATRICULE_C20}` | un caractère par case (cases vides au-delà de la longueur) |
| `${MATRICULE}` | matricule d'un seul tenant (usage secondaire) |
| `${VILLE_EMISSION}`, `${DATE_EMISSION}` | « Yaoundé, le … » ; modifiable |
| `${QR}` | image du QR code |
Texte fixe du gabarit : visa de la décision n° 90/11/MINESEC/CAB du 21 mars 2011, « Par conséquent l'établissement… » et formule finale, bilingues, comme sur le spécimen.

## 4. QR code et vérification
- Le QR encode `https://<domaine>/verifier/<jeton>` ; `jeton` = 32 caractères aléatoires générés à la création de l'attestation, **sans lien déductible** avec le matricule.
- La page publique `/verifier/<jeton>` (aucune authentification, limitée en débit : limite haute par adresse IP, plus stricte pour les jetons inconnus) affiche : nom de l'établissement, matricule, direction, date du RN, état de l'attestation (**valide** / **annulée** / **non encore signée** tant que le scan signé manque), et le message « ce document est conforme aux données du répertoire ». Ce message n'est affiché que si le document est signé et si les données imprimées, figées dans chaque version, sont encore celles du répertoire ; sinon la page signale que des informations ont changé, sans dire lesquelles. **Aucune donnée personnelle** (fondateur, chef, contacts).
- La base fait foi : une altération du Word ne change pas la page de vérification.

## 5. Cycle de vie de l'attestation
1. `GENEREE` : .docx créé (stocké, versionné ; regénérer crée une nouvelle version, l'ancienne reste archivée). Le numéro et la date saisis sont mémorisés.
2. `SIGNEE` : le scan signé est téléversé (type `ATTESTATION_SIGNEE`).
3. `REMISE` : date et personne à qui l'attestation a été remise (facultatif).
4. `ANNULEE` : possible par un directeur ou le super-administrateur, avec motif (RG-83) ; la page de vérification l'indique.
Toutes les étapes sont journalisées.

## 6. Cas particuliers
- Établissement **importé** : génération possible à la demande (duplicata) ; le RN et la date viennent des données importées.
- **Technique / polyvalent / normal** : le gabarit adapte « Cycles et type d'enseignement » (ex. « 1er et 2nd cycles — Enseignement technique commercial »).
- Établissement avec **plusieurs sous-systèmes** (bilingue) : « Bilingue ».
- Extension ultérieure : une **nouvelle attestation** peut être générée (données courantes) sans toucher au matricule.
