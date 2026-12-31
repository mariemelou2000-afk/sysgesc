# 07 — Workflow d'immatriculation

## 1. Acteurs
- **Agent (cadre)** : saisit, enregistre, soumet. Valide aussi GPS et photos.
- **Responsable / Directeur** : valide, génère le matricule et l'attestation.
- **Établissement** : après validation, complète son profil.

## 2. États du dossier (`statut_dossier`)
`BROUILLON` → `INCOMPLET` ⇄ `BROUILLON` → `A_VALIDER` → `VALIDE` ; depuis `A_VALIDER` : `REJETE` (retour possible en `INCOMPLET`).

| Transition | Acteur | Garde-fous |
|---|---|---|
| (création) → `BROUILLON` | agent | périmètre autorise la création |
| `BROUILLON` → `INCOMPLET` | agent / système | l'agent enregistre en attendant un complément ; motif facultatif |
| `BROUILLON`/`INCOMPLET` → `A_VALIDER` | agent | contrôles RG-01 (y compris branche pour le normal et natures techniques pour le technique et le polyvalent) à RG-03 satisfaits (bloquants : messages précis par champ) |
| `A_VALIDER` → `VALIDE` | responsable ou directeur du périmètre | **génère le matricule** (`06`), passe à l'attestation ; l'agent qui a soumis ne valide pas son propre dossier si `separation_des_taches` est activée (option, défaut activé) |
| `A_VALIDER` → `INCOMPLET` | responsable | renvoi avec commentaire obligatoire |
| `A_VALIDER` → `REJETE` | responsable | motif obligatoire |

Les établissements importés reçoivent un dossier `VALIDE` (source `IMPORT`). Le statut est porté par `dossier_immatriculation` ; `etablissement.statut_dossier` en est le miroir en lecture seule. Mettre en œuvre avec `symfony/workflow` ; chaque transition est journalisée et déclenche une notification.

## 3. Écrans du dossier (formulaire en étapes, enregistrement à chaque étape)
1. **Identité** : nom ; ordre ; type (déduit ou choisi) ; branche (normal) ; natures techniques (technique/polyvalent).
2. **Actes** : création (référence, date, pièce) ; ouverture (référence, date, pièce) ; transformation/extension (facultatif).
3. **Localisation** : arrondissement (ou département puis arrondissement) ; zone ; ville ; chefferie.
4. **Position GPS** : coordonnées, carte ou position de l'appareil (facultatif).
5. **Contacts** : adresse, téléphone, email, site web.
6. **Profil d'immatriculation** : sous-système ; cycles ; régime ; mode de fonctionnement ; titre de propriété et superficie.
7. **Fondateur** (établissement privé seulement, RG-35) : personne physique ou morale.
8. **Chefs d'établissement** : nom, prise de fonction, contacts.
9. **Pièces** : arrêtés de création et d'ouverture ; demande d'immatriculation et diplôme du fondateur (facultatifs, établissement privé seulement).
10. **Récapitulatif** : liste des champs manquants, bouton « Soumettre à validation ».

Une barre d'état affiche à tout moment ce qui manque pour soumettre.

À l'étape **Position GPS**, dès qu'une position est saisie, la **vérification de proximité** s'exécute (`13` §7.5) : le nombre d'établissements voisins et leur liste s'affichent, sans bloquer la saisie. Le résultat est visible du validateur sur l'écran de validation.

## 4. Correspondance avec la « Demande d'immatriculation » papier
| Rubrique de la demande | Champ de la plateforme |
|---|---|
| 1. Nom de l'établissement | `etablissement.nom` |
| 2. Région, département | déduits de l'arrondissement |
| 3. Arrondissement, chefferie 3e degré ou quartier | `arrondissement_id`, `chefferie` (+ `ville`) |
| 4. Titre de propriété et superficie | `titre_propriete`, `superficie_m2` |
| 5. Adresse et contact | `adresse`, `telephone`, `email` |
| 6. Références de création | acte `CREATION` |
| 7. Références d'ouverture | acte `OUVERTURE` |
| 8–10. Transformation, 2e ouverture, extension | actes `EXTENSION` (facultatifs) |
| 11. Autres références | `acte.objet` / commentaire du dossier |
| 12. Cycles et spécialités | `cycle_id`, natures techniques et classes ouvertes (profil) |
| 13. Ordre d'enseignement et obédience | `ordre_id` |
| 14. Type d'enseignement | `type_enseignement_id` (+ `branche_id`) |
| 15. Sous-système ; mode de fonctionnement | `sous_systeme_id` ; `mode_fonctionnement_id` |
| 16. Fondateur | `fondateur` |
| Pièces jointes | diplôme du fondateur, arrêtés de création, d'ouverture, d'extension |

## 5. Après la validation
1. Le matricule et le RN sont figés. L'identité, la localisation, le profil d'immatriculation, le fondateur et les arrêtés de création et d'ouverture (avec leurs pièces) ne sont plus modifiables que par un compte ayant `immatriculation.valider` dans son périmètre. L'établissement apparaît dans le répertoire.
2. L'établissement **crée lui-même son compte** (`14`, RG-120) tant qu'il est « ouvert et fonctionnel » ; si une adresse figure au dossier, un courriel l'y invite, sinon la direction lui communique l'adresse de la plateforme.
3. L'agent ou le responsable **génère l'attestation Word** (`09`), ajuste numéro et date, imprime, fait signer.
4. Le scan signé est téléversé ; statut de l'attestation `SIGNEE`, puis `REMISE`.
5. L'établissement complète son **profil** (classes ouvertes, commodités, photos, position GPS à valider) ; des rappels sont envoyés tant que l'indicateur de complétude est incomplet (jamais bloquant).

## 6. Notifications (module 1)
Mécanisme commun : service de notifications (US-024, RG-130 à RG-133).
Dans l'application, et par email quand l'adresse existe :
- aux validateurs : « dossier à valider » ;
- à l'agent : dossier renvoyé / rejeté / validé ;
- aux agents du périmètre : « position GPS à valider », « photos à valider » ;
- à l'établissement : invitation à créer le compte (si une adresse est connue), rappel de complétude du profil, médias ou GPS validés/rejetés.

## 7. Extensions après immatriculation
Un acte d'extension est saisi sur la fiche (référence, date, type, pièce) par un agent habilité, puis **appliqué** par un responsable. L'application déclenche l'effet du type (`types_extension.csv`) : mise à jour des cycles, ajout de natures, passage au polyvalent avec transfert à la DESTP. Le matricule ne change jamais. Un établissement transféré reste consultable (lecture) par la direction d'origine.

**Cas du passage au polyvalent (initié par la DESTP)** : l'agent DESTP retrouve l'établissement général par la **recherche ciblée** (exception B, `03`), saisit l'extension (référence, date, pièce, natures techniques) ; un responsable DESTP l'applique. L'établissement est alors transféré à la DESTP (DESG en lecture seule, notifiée). Avant l'application, rien ne change pour la DESG, hormis la visibilité de l'acte en attente.
