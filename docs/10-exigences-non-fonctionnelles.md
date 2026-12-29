# 10 — Exigences non fonctionnelles et architecture

## 1. Architecture cible
- **Backend** : Symfony (LTS), PHP 8.3, Doctrine ORM/Migrations, MariaDB. API JSON `/api/*`, documentée (OpenAPI).
- **Frontend** : React + TypeScript + Vite, PWA (`vite-plugin-pwa`), publié dans `public/`. Même domaine que l'API.
- **Tâches asynchrones** : Symfony Messenger (transport Doctrine) exécuté par cron/superviseur (import, génération de documents, emails).
- **Stockage fichiers** : dossier hors racine web (`var/storage`), servi via contrôleur autorisé ; miniatures générées.
- **Carte** : Leaflet + tuiles OpenStreetMap (chargement économe).
- **API Platform** est retenu par défaut pour les CRUD des référentiels (nombreuses tables administrables) ; contrôleurs dédiés pour le workflow, le matricule, l'import, l'attestation et la recherche. L'agent peut proposer une alternative **documentée dans `12`** avant de commencer.

## 2. Sécurité
- Authentification par session (cookie HttpOnly/Secure/SameSite=Lax) + CSRF ; mots de passe hachés (Argon2id/bcrypt) ; verrouillage progressif ; limitation de débit (connexion, vérification publique, **inscription des établissements**) ; protection anti-robot sur les formulaires publics ; messages génériques contre l'énumération (`14`).
- Autorisation par **Voters** ; tests systématiques « autorisé/refusé » par rôle et par périmètre.
- Validation stricte des entrées ; protection XSS/CSRF/SQLi ; en-têtes de sécurité (CSP, HSTS, etc.).
- Fichiers : type MIME réel, taille maximale (ex. 10 Mo/image, 20 Mo/PDF), nettoyage des métadonnées EXIF sensibles (hors GPS si utile), antivirus (ClamAV) si disponible.
- Journal d'audit non modifiable ; conservation ≥ 5 ans.
- Sauvegardes quotidiennes de la base et des fichiers, copie hors site, restauration testée.
- Données personnelles : minimisation, accès restreint, pas d'exposition publique.

## 3. Performance et disponibilité
- Géospatial et consultation (`13`) : requête de rayon ≤ 50 km sur 10 000 établissements < 500 ms (rectangle englobant indexé + Haversine) ; recherche filtrée < 1 s ; carte chargée par emprise avec regroupement ; exports volumineux asynchrones ; limitation de débit de la proximité.
- Liste d'établissements paginée côté serveur ; recherche < 1 s sur 10 000 établissements ; génération d'une attestation < 5 s.
- Fonctionnement sur connexion lente : pages légères, photos compressées côté client avant envoi, reprise d'envoi.
- Disponibilité visée : 99 % hors maintenance planifiée.

## 4. Internationalisation (FR/EN) et conception mobile first

### 4.1 Internationalisation
- **Deux langues complètes** : français et anglais, **à parité** sur toute la plateforme (RG-93 à RG-96).
- **Périmètre traduit** : interface React (`react-i18next`), messages de validation et d'erreur de l'API (Symfony Translator, catalogues `messages.fr.yaml` / `messages.en.yaml`, **clés** de traduction renvoyées par l'API avec paramètres), courriels et notifications (dans la langue du destinataire), modèle et rapport d'import, pages publiques, libellés des référentiels (`libelle_fr`/`libelle_en`), PDF/Word générés.
- **Langue active** : préférence enregistrée par utilisateur ; sinon langue du navigateur ; sinon français. Les comptes établissement ont leur langue modifiable. Le sélecteur de langue est visible sur chaque écran (connexion, pages publiques comprises).
- **Aucune chaîne en dur** dans le code (ni PHP ni TypeScript) : tout passe par des clés.
- **Contrôle automatique en CI** : un test échoue si une clé existe dans une langue et pas dans l'autre, ou si un texte en dur est détecté (règle ESLint dédiée).
- Formats : dates `JJ/MM/AAAA` (FR) et `DD/MM/YYYY` (EN, même ordre au Cameroun anglophone, paramétrable), séparateurs numériques selon la langue ; fuseau Africa/Douala.
- Les données saisies par les utilisateurs ne sont pas traduites (RG-95).

### 4.2 Mobile first
- Conception, développement et tests **d'abord sur téléphone** (largeur de référence 360 px, jusqu'à 320 px toléré), puis tablette et ordinateur (points de rupture ≥ 768 px et ≥ 1200 px).
- Principes : une colonne ; formulaires en **étapes courtes** avec enregistrement à chaque étape ; **zones tactiles ≥ 44 px** ; tableaux transformés en **cartes** sur mobile ; filtres dans un tiroir ; navigation par barre inférieure ou menu repliable ; boutons d'action principaux accessibles au pouce.
- Fonctions de terrain optimisées mobile : capture de **photo depuis l'appareil**, **position GPS du téléphone**, pointage sur carte, envoi en reprise après coupure.
- **Budget de performance** (cibles) : JavaScript initial < 300 Ko compressé ; premier affichage utile < 3 s sur connexion 3G simulée ; images compressées côté client avant envoi.
- Les tests de recette se font **sur de vrais téléphones** (Android d'entrée de gamme inclus) et pas seulement en émulation.
- **PWA** : installable ; coque de l'application mise en cache ; **pas de synchronisation hors-ligne des données** au module 1.
- Accessibilité visée : WCAG 2.1 AA pour les écrans principaux ; contrastes lisibles en plein soleil ; messages d'erreur précis (champ + raison).

## 5. Maintenabilité
- Code organisé par domaine (`Etablissement`, `Immatriculation`, `Referentiel`, `Utilisateur`, `Import`, `Attestation`).
- Modèle extensible : la saisie annuelle (module futur) se rattache à `etablissement` + année scolaire, sans modifier les tables du module 1.
- Intégration continue : lint (PHP-CS-Fixer, PHPStan niveau élevé, ESLint), tests, migrations vérifiées.
- Configuration par variables d'environnement ; aucun secret dans le dépôt.
- Journalisation applicative (Monolog) distincte de l'audit métier.

## 6. Données et conformité
- Encodage UTF-8 partout ; fuseau d'affichage Africa/Douala ; stockage UTC.
- Export CSV/Excel des listes (filtrées par périmètre).
- Politique de conservation : établissements et matricules conservés indéfiniment ; fichiers téléversés conservés tant que l'établissement existe, **sauf les photos** : une photo supprimée ou remplacée est effacée aussitôt, une photo rejetée après 30 jours (`medias.rejet_jours`, `[À CONFIRMER]`) ; le journal d'audit en garde la trace.
- Journal des inscriptions conservé 5 ans (`inscription.journal_annees`, `[À CONFIRMER]`), codes de vérification effacés 30 jours après leur expiration (`inscription.codes_jours`, `[À CONFIRMER]`).
- Fichier, lignes et rapport d'un import effacés après 90 jours (`import.conservation_jours`) ; sa trace et ses totaux restent. Justificatif d'une demande de compte rejetée ou expirée effacé 90 jours après sa clôture (`inscription.justificatif_jours`).

## 7. Environnement
- Serveur avec accès shell/cron, PHP 8.3 (extensions : intl, gd/imagick, zip, xml, mbstring, pdo_mysql, sodium), MariaDB LTS, serveur web (Nginx/Apache) en HTTPS, SMTP pour les emails (SMS : passerelle à définir).
- Environnements : développement, recette, production.
