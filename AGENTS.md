# AGENTS.md — Plateforme de gestion des établissements d'enseignement secondaire (MINESEC, Cameroun)

Ce fichier est le point d'entrée pour tout agent IA (Claude, Gemini, ou autre). Lis-le en entier avant d'écrire du code.

## 1. Mission
Construire, par jalons, une plateforme web pour le Ministère des Enseignements Secondaires. **Module 1 (périmètre actuel)** : immatriculation des établissements, import des établissements existants, fiche et profil de l'établissement, actes (création, ouverture, extension), attestation d'immatriculation. Les autres modules (documents échangés, notifications avancées, subventions, cartographie globale, saisie annuelle) viendront plus tard : **ne les implémente pas, mais ne ferme aucune porte** (modèle extensible).

## 2. Ordre de lecture
**Toujours lire au démarrage** (courts, indispensables) : `docs/01-vision-perimetre.md`, `docs/02-glossaire.md`, `docs/05-regles-gestion.md` (règles RG-xx, source de vérité métier), puis les stories du jalon courant dans `docs/11-backlog.md`.

**Ensuite, selon le jalon** (ne lis pas tout d'un coup : cela encombre inutilement le contexte) :
| Jalon | Documents à lire en plus |
|---|---|
| 0 Fondations | `10-exigences-non-fonctionnelles.md` |
| 1 Référentiels | `04-modele-donnees.md`, `06-matricule.md` (§1, §3, §4 bis), `referentiels/README.md` |
| 2 Utilisateurs et rôles | `03-roles-permissions.md`, `04-modele-donnees.md` (§3) |
| 3 Fiche établissement | `04-modele-donnees.md`, `07-workflow-immatriculation.md` (§3, §4) |
| 4 Immatriculation, matricule, attestation | `06-matricule.md` (en entier), `07-workflow-immatriculation.md`, `09-attestation.md`, `referentiels/tests/` |
| 5 Import | `08-import-existants.md`, `06-matricule.md` (§6), `referentiels/README.md` |
| 6 Profil et compte établissement | `14-compte-etablissement.md`, `04-modele-donnees.md`, `03-roles-permissions.md` (§3 bis) |
| 7 Consultation, carte, proximité | `13-consultation-carte-proximite.md`, `03-roles-permissions.md` (exceptions) |
| 8 Extensions et transferts | `07-workflow-immatriculation.md` (§7), `03-roles-permissions.md` (exception B), RG-45 |
| 9 Durcissement et recette | `10-exigences-non-fonctionnelles.md`, scénarios de recette de `11-backlog.md` |

`docs/12-decisions-et-questions-ouvertes.md` : tout ce qui est marqué `[À CONFIRMER]` est une hypothèse **configurable**, jamais une vérité. Les données de référence sont dans `referentiels/` (CSV) ; leur README explique les anomalies connues.

## 3. Stack imposée
- Serveur dédié (accès cron). **PHP 8.3**, **Symfony** (dernière LTS compatible PHP 8.3), **Doctrine ORM + Migrations**, **MariaDB** (LTS récente).
- API JSON sous `/api`. Front **React + TypeScript (Vite)**, construit en **PWA**, servi depuis le même domaine (le build est publié dans `public/`). Pas de CORS.
- Authentification : session par cookie sécurisé (HttpOnly, Secure, SameSite) + protection CSRF. Pas de JWT en `localStorage`.
- Autorisation : **Symfony Voters** (côté serveur, toujours). Jamais seulement dans l'interface.
- Workflow : composant **symfony/workflow**.
- CRUD des référentiels : **API Platform** (retenu par défaut) ; contrôleurs dédiés pour matricule, workflow, import, attestation, recherche. Front en **TypeScript** strict (pas de JavaScript simple).
- Documents : `phpoffice/phpword` (gabarits .docx), `endroid/qr-code`, `phpoffice/phpspreadsheet` (import).
- Carte : Leaflet + OpenStreetMap. i18n : français et anglais (`react-i18next` ; colonnes `libelle_fr`/`libelle_en` en base).
Tu peux proposer une alternative **uniquement** en l'écrivant dans `docs/12-decisions-et-questions-ouvertes.md` et en attendant validation.

## 4. Règles non négociables
1. **Aucune liste de choix codée en dur.** Toute liste (ordres, types, sous-systèmes, cycles, statuts, niveaux, spécialités, natures, types de locaux, géographie, etc.) est une table modifiable par le super-administrateur. Les éléments qui pilotent la logique portent une **clé technique stable** (`code`), distincte du libellé. Désactiver plutôt que supprimer tout élément déjà utilisé.
2. **Le matricule est immuable.** Généré une seule fois, stocké en dur avec un instantané de ses composantes et la version de codification. Aucune mise à jour ultérieure, protégée dans le code **et** en base (voir `docs/06`).
3. **Cloisonnement par direction, puis par secteur (public/privé) et par branche (normal).** Appliqué côté serveur sur chaque lecture et chaque écriture, y compris les listes, les exports et la recherche.
4. **Traçabilité complète** : journal d'audit de toute création/modification/suppression (qui, quand, avant, après).
5. **Séquence du numéro d'ordre** : verrou transactionnel + contrainte d'unicité. Jamais d'auto-incrément pour le matricule.
6. **Données personnelles** (fondateurs, chefs d'établissement) : accès restreint, jamais exposées sur la page publique de vérification.
7. **Bilingue FR/EN à parité** : aucune chaîne en dur ; clés de traduction partout (interface, API, courriels, documents, import) ; contrôle de parité des catalogues en CI (`docs/10` §4.1, RG-93 à RG-96).
8. **Mobile first** : chaque écran est conçu d'abord pour 360 px, puis étendu ; toute fonction du module 1 doit marcher sur téléphone (`docs/10` §4.2, RG-97).
9. **Le modèle d'import est généré par la plateforme** (versionné, adapté au périmètre, listes à jour) : ne jamais le livrer comme fichier statique (`docs/08` §3 bis).
10. **Filtres pilotés par un catalogue** (`champ_filtrable`), jamais par du SQL ou des fragments fournis par le client ; les filtres issus des référentiels (commodités, locaux, spécialités, niveaux) se créent **automatiquement**. Le périmètre est toujours appliqué côté serveur (`docs/13` §3.5).
11. **Deux exceptions limitatives au cloisonnement, et aucune autre** : (A) la vérification de proximité ; (B) la recherche ciblée et l'extension technique initiées par la DESTP (passage au polyvalent). Chacune ne renvoie hors périmètre que les champs minimaux définis dans `docs/03`, est journalisée, limitée en débit, et n'accorde **aucun autre droit**. Ne jamais les étendre à d'autres fonctions.
12. Ne jamais inventer un code, un libellé officiel ou une règle. En cas de doute : `[À CONFIRMER]`, comportement configurable, et note dans le doc 12.
13. **Aucune validation d'immatriculation réelle avant l'initialisation de la séquence** (import ou initialisation manuelle) : la génération du matricule est refusée tant que `sequence_matricule.initialisee` est faux (E07). Les notifications passent toutes par le service unique de `US-024`.
14. **Compte établissement** : accès conditionné au statut « ouvert et fonctionnel », **vérifié à chaque requête** ; inscription avec vérification d'identité ; **messages génériques** (aucune énumération possible) ; jamais de création automatique de compte (`docs/14`, RG-120 à RG-129).

## 5. Conventions
- **Langue du domaine** : entités, tables et champs en français sans accents, `snake_case` en base (`etablissement`, `arrondissement`, `date_ouverture`). Suffixes techniques en anglais (`Controller`, `Repository`, `Voter`). Libellés d'interface via clés i18n.
- Identifiants techniques : `id` entier auto-incrémenté (sauf mention contraire), `code` texte stable pour les référentiels.
- Dates en UTC en base, affichage `Africa/Douala`.
- Toute migration est versionnée ; les référentiels sont chargés par **fixtures idempotentes** depuis `referentiels/*.csv`.
- Tests : PHPUnit (unitaires sur matricule, voters, workflow ; fonctionnels sur API), tests front avec Vitest. Le matricule a une suite de tests dédiée alimentée par `referentiels/tests/`.
- Commits petits, un par story ; référence la story (`US-xxx`).

## 6. Définition de « terminé » pour une story
Critères d'acceptation de `docs/11-backlog.md` satisfaits ; autorisations testées (cas autorisé **et** refusé) ; audit en place ; textes FR/EN ; migrations + fixtures ; pas de donnée en dur ; documentation mise à jour si une règle change.

## 7. Comment travailler
- Avant de commencer un jalon : relis ses stories et les règles RG concernées ; liste les `[À CONFIRMER]` qui l'affectent.
- Si une règle manque ou se contredit, ne tranche pas en silence : ajoute la question dans `docs/12`, applique l'hypothèse documentée, rends-la configurable.
- Après chaque jalon : lance les tests, vérifie les jeux d'essai (`referentiels/tests/`), résume ce qui est fait et ce qui reste.
- **Dépendances entre jalons** : si une story dépend d'entités d'un jalon ultérieur, teste-la avec des objets simulés et reporte-toi à la table « Dépendances entre jalons et tests différés » de `docs/11` pour savoir quand ajouter le test réel. Ne remonte jamais du code d'un jalon futur pour contourner une dépendance.
