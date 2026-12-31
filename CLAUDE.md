@AGENTS.md

## Claude Code

- Travaille **un jalon à la fois** avec la commande `/jalon <numéro>` ; fais relire le travail avec `/revue <numéro>`.
- **Mode Plan obligatoire** avant d'écrire du code pour les jalons 2 (permissions) et 4 (matricule, workflow, attestation) : propose le plan, attends la validation.
- Les fichiers `docs/`, `referentiels/`, `AGENTS.md` et `CLAUDE.md` sont la **spécification** : ne les modifie pas sans le dire. Seuls `docs/12-decisions-et-questions-ouvertes.md` (journal des décisions, section E) et les commentaires `[À CONFIRMER]` se mettent à jour en cours de route, après accord.
- Lance les tests (`composer test`, `npm test`) **avant** chaque commit ; un commit par story, message au format `US-xxx : résumé`.
- Quand tu crées les commandes du projet (installation, tests, lancement), ajoute-les à la section « Commandes » ci-dessous.

## Commandes
Prérequis : WAMP (PHP 8.3, MariaDB sur le port 3307), Composer, Node ≥ 22.22, et un fichier `.env.local` contenant `APP_ENV=dev` (sans lui, l'environnement est `prod`).

| But | Commande |
|---|---|
| Installer | `composer install` puis `npm install` |
| Créer la base | `php bin/console doctrine:database:create --if-not-exists --env=dev` |
| Migrer la base | `php bin/console doctrine:migrations:migrate --env=dev` |
| Charger les listes de référence (à relancer sans risque : ajoute seulement ce qui manque) | `php bin/console app:referentiels:charger` |
| Créer un super-administrateur | `php bin/console app:utilisateur:creer-super-admin` (demande l'adresse, le nom et le mot de passe) |
| Débloquer un super-administrateur dont les courriels n'arrivent pas | `php bin/console app:utilisateur:mot-de-passe-provisoire <adresse>` (affiche un mot de passe valable 72 h, à changer à la connexion) |
| Construire le front dans `public/` | `npm run build` |
| Construire l'archive à envoyer en ligne, `build/production/sysgesc-prod-….zip` (dernier commit seulement, environ 5 min) | `bash bin/build-prod.sh` |
| Ouvrir l'application | `http://sysgesc.local` (hôte virtuel WAMP dont la racine est le dossier du projet) |
| Lancer sans hôte virtuel | `composer serveur` (`http://localhost:8000`) |
| Développer le front | `npm run dev` (relaie `/api` vers `sysgesc.local`, ou vers `API_URL`) |
| Envoyer les courriels, préparer les grands exports et traiter les imports (tâche planifiée, chaque minute) | `php bin/console messenger:consume courriels exports imports --time-limit=50 --memory-limit=256M` |
| Lancer toutes les tâches de chaque jour, sauvegarde comprise (une seule ligne de cron) | `php bin/console app:taches:quotidiennes` |
| Contrôler l'hébergement avant l'installation : extensions, dossiers, MariaDB, déclencheurs | `php bin/console app:hebergement:verifier` |
| Clore les demandes de compte de plus de 30 jours (tâche planifiée, chaque jour) | `php bin/console app:compte-etablissement:expirer-demandes` |
| Rappeler aux établissements ce qui manque à leur profil (tâche planifiée, chaque jour ; au plus un rappel par semaine et par établissement) | `php bin/console app:compte-etablissement:rappeler-profils` |
| Effacer ce qui a dépassé sa durée de conservation : photos rejetées, fichiers exportés, fichiers importés, justificatifs des demandes closes, journal des inscriptions, codes expirés (tâche planifiée, chaque jour) | `php bin/console app:donnees:purger` |
| Sauvegarder la base et les fichiers (tâche planifiée, chaque jour) | `php bin/console app:sauvegarde:creer` (dossier `var/sauvegardes`, ou `SAUVEGARDE_DOSSIER`) |
| Contrôler une sauvegarde, puis la restaurer dans une base vide | `php bin/console app:sauvegarde:verifier [nom]`, puis `php bin/console app:sauvegarde:restaurer <nom>` |
| Tests PHP (bases `sysgesc_test`, `sysgesc_test_2`…, une par processus) | `composer test` ; un seul fichier : `php vendor/bin/phpunit tests/Functional/…` |
| Mesurer sur 10 000 établissements, hors de `composer test` : l'import (environ 4 min), puis la recherche et les autres écrans (30 s chacun) | `php -d memory_limit=1G vendor/bin/phpunit tests/Volume` ; une seule mesure : ajouter `/RechercheVolumeTest.php` ou `/EcransVolumeTest.php` |
| Tests front | `npm test` |
| Installer le navigateur des tests visuels (une fois) | `npx playwright install --only-shell chromium` |
| Tests visuels (320, 360, 768 et 1280 px) | `npm run test:visuel` ; après un changement d'aspect voulu : `npm run test:visuel -- --update-snapshots=all`, puis relire les images de `frontend/visuel/captures/` |
| Tests de l'installation et du mode hors ligne | `npm run build`, puis `npm run test:pwa` |
| Recette : les scénarios de `docs/11` sur les listes livrées | `composer test:recette` |
| Parcours complet sur téléphone simulé, en 3G, avec la base `sysgesc_test_recette` (environ 3 min) | `npm run build`, puis `npm run test:recette` |
| Refaire les icônes après un changement de `frontend/public/pwa/icone.svg` | `node frontend/scripts/generer-icones.mjs` |
| Voir les écrans de démonstration | `npm run dev`, puis `/demonstration/liste` et `/demonstration/formulaire` (absents du build) |
| Lint et types | `composer lint`, `npm run lint`, `npm run typecheck` |
| Corriger le style PHP | `composer format` |

En développement, les courriels ne sont pas envoyés : ils sont écrits dans `var/courriels/` (à ouvrir avec le navigateur).

Installer, mettre à jour, surveiller et sauvegarder en ligne : `docs/exploitation/`.

En production, `.env.local` doit définir `APP_ENV=prod`, `APP_SECRET`, `APP_URL` (adresse publique, utilisée dans les courriels), `DATABASE_URL`, `MAILER_DSN` et `MAILER_FROM`. Facultatifs : `SAUVEGARDE_DOSSIER`, `HSTS_SECONDES`, `ANTIVIRUS_ADRESSE`.
