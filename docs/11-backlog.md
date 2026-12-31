# 11 — Backlog par jalons

Travailler **un jalon à la fois**, dans l'ordre. **L'ordre d'exécution est celui des jalons** ; les identifiants US ne sont pas strictement séquentiels (ajouts successifs). Chaque story : critères d'acceptation (CA) vérifiables. Les règles `RG-xx` sont dans `05`. Les sections « Jalon » se terminent par une démonstration et les tests.

## Dépendances entre jalons et tests différés
Quand une story s'appuie sur des entités qui n'existent qu'à un jalon ultérieur, elle est **testée avec des objets simulés** (fixtures, doubles) à son propre jalon ; le **test d'intégration réel** devient un critère d'acceptation de la story qui crée l'entité. Ce n'est pas une dérogation : les deux tests sont obligatoires.
| Story (jalon) | Dépend de | Test avec simulation | Test réel (story, jalon) |
|---|---|---|---|
| US-012 à US-017 (1) | rôle super-administrateur | garde minimale d'US-007 | rôles complets : US-020, US-021 (2) |
| US-017 (1) | `numero_ordre` des établissements | valeur comparée à la valeur courante seulement | comparaison au plus grand `numero_ordre` existant : US-030 (3) et US-041 (4) |
| US-013 (1) | établissements immatriculés | compteur simulé (0 en attendant) | nombre réel d'établissements concernés : US-041 (4) |
| US-021 (2) | établissements | cibles simulées (objet portant direction courante, direction de création, secteur, branche) | Voters sur de vraies fiches : US-030 et US-038 (3) |
| US-023 (2) | établissements | compte rattaché à une cible simulée | accès réel limité à son établissement : US-030 (3) |
| US-024 (2) | établissements, GPS | type d'événement fictif `NOTIFICATION_TEST`, périmètre simulé | `GPS_A_VALIDER` de bout en bout : US-036 (3) ; `DOSSIER_A_VALIDER` : US-044 (4) |

---
## Jalon 0 — Fondations
**US-001 Squelette du projet.** Dépôt Symfony + React/**TypeScript**/Vite (TypeScript strict), API Platform, CI, lint, tests, migrations, configuration par environnement.
CA : `composer test` et `npm test` passent en CI ; le build front est publié dans `public/` et servi par Symfony ; page d'accueil et `/api/health` répondent.

**US-002 Authentification.** Connexion/déconnexion, session sécurisée, CSRF, verrouillage progressif, réinitialisation du mot de passe par lien à usage unique.
CA : 5 échecs successifs verrouillent temporairement le compte ; le lien de réinitialisation expire et ne sert qu'une fois ; aucun jeton en `localStorage`.

**US-003 Journal d'audit.** Écouteur Doctrine enregistrant création/modification/suppression (avant/après, utilisateur, IP).
CA : toute écriture sur les entités métier crée une entrée ; le journal n'est modifiable ni par l'API ni par l'interface.

**US-004 Internationalisation FR/EN.** Catalogues FR et EN (front et back) ; préférence de langue par utilisateur ; détection du navigateur ; sélecteur visible partout (connexion et pages publiques compris) ; libellés `libelle_fr/en` renvoyés selon la langue ; messages d'erreur de l'API sous forme de clés traduites ; courriels dans la langue du destinataire.
CA : RG-93 à RG-95 ; aucune chaîne en dur (règle ESLint + revue PHP) ; **un test CI échoue** si une clé manque dans une langue ; un libellé de référentiel EN manquant retombe sur le FR et est signalé dans l'administration ; la langue choisie persiste après reconnexion.

**US-005 Coque PWA.** Manifeste, service worker (cache de la coque), installable sur mobile.
CA : audit Lighthouse PWA « installable » ; l'application affiche une page hors-ligne explicite sans réseau.

**US-006 Socle mobile first.** Système de composants (grille, formulaires en étapes, tableaux→cartes, tiroir de filtres, barre de navigation mobile, boutons tactiles ≥ 44 px) conçu à partir de 360 px.
CA : RG-97 ; les écrans de démonstration (connexion, liste, formulaire en 3 étapes) sont utilisables à 360 px et à 1280 px ; budget JS initial < 300 Ko compressé ; test visuel automatisé (captures 360/768/1280).

**US-007 Compte super-administrateur initial et garde d'accès minimale.** Table `utilisateur` minimale (identifiant, email, mot de passe haché, rôle), commande console `app:utilisateur:creer-super-admin`, et garde protégeant toutes les routes `/api/admin/**` : accès réservé au rôle `SUPER_ADMIN`.
CA : la commande crée un compte actif et refuse un doublon ; un utilisateur connecté sans ce rôle reçoit un refus (403) sur une route d'administration, un anonyme est refusé (401) ; aucun mot de passe en clair dans les journaux ; la garde sera **étendue sans être réécrite** par les Voters de US-021 (jalon 2).

---
## Jalon 1 — Référentiels et administration
*Tous les écrans d'administration de ce jalon sont protégés par la garde d'US-007.*

**US-010 Modèle des référentiels.** Tables du gabarit R et des référentiels `04` ; migrations.
CA : toutes les tables existent avec contraintes d'unicité sur `code` ; aucun enum métier codé en dur hors clés techniques documentées.

**US-011 Chargement initial.** Fixtures idempotentes depuis `referentiels/*.csv` (commande `app:referentiels:charger`).
CA : relancer la commande ne crée aucun doublon ; 10 régions, 58 départements, 353 arrondissements, 95 spécialités chargés ; les lignes `a_verifier` sont marquées.

**US-012 Écrans d'administration des listes.** Ajouter, modifier, désactiver, réordonner n'importe quel élément ; recherche et filtres.
CA : un élément utilisé ne peut pas être supprimé (RG-71) ; le `code` n'est plus modifiable après usage ; modification journalisée.

**US-013 Gestion des codes du matricule + versions.** Édition des `code_matricule` (régions, départements, arrondissements, ordres, sous-systèmes, modes, cycles, règles du type) ; validation de format et d'unicité ; création d'une `codification_version` ; compteur « N établissements concernés ».
CA : RG-72 ; code invalide refusé avec message ; modification journalisée (ancienne/nouvelle valeur).

**US-014 Natures et spécialités.** Classement des spécialités par nature (M2M) depuis un écran de reclassement massif (sélection multiple, recherche, filtres « sans nature »).
CA : une spécialité peut avoir plusieurs natures ; un export CSV de la table est disponible.

**US-015 Règles de code du type.** Écran des règles (`type`, `signature_natures`, `code`) avec ajout de combinaisons et indication des combinaisons possibles sans règle.
CA : ajouter `AGRICOLE+INDUSTRIEL → TZ` rend cette combinaison utilisable ; le code doit respecter 1 à 2 caractères et être unique.

**US-017 Initialisation de la séquence nationale (écran super-administrateur).** État « non initialisée » à l'installation, visible par une bannière dans l'administration ; initialisation manuelle (valeur, motif, confirmation) pour une installation sans données héritées ; la valeur ne peut qu'augmenter ; journalisée. Accès protégé par la garde d'US-007.
CA : `06` §4 quater ; tant que la séquence n'est pas initialisée, toute génération de matricule est refusée avec un message clair (E07) ; au jalon 1, refus d'une valeur **inférieure à la valeur courante** ; seul le super-administrateur y accède. **Le contrôle contre le plus grand `numero_ordre` existant est ajouté et testé au jalon 3** (CA d'US-030), dès que la table des établissements existe.

---
## Jalon 2 — Utilisateurs, rôles, périmètres
**US-020 Utilisateurs et périmètres.** CRUD utilisateurs, rôles, lignes de périmètre (direction/secteur/branche, global lecture), rattachement à une unité organisationnelle.
CA : un utilisateur peut avoir plusieurs périmètres ; `ETABLISSEMENT` est lié à un établissement.

**US-021 Voters d'accès.** Lecture/écriture selon `03` §4 (direction courante vs création, secteur, branche).
CA : tests automatisés sur des **cibles simulées**, couvrant : DESG ne voit pas une cible DESTP ; sous-directeur privé ne voit pas le public ; global lecture ne modifie rien ; après transfert la direction d'origine lit mais n'écrit plus ; les exceptions A et B n'élargissent rien d'autre. Les listes et exports filtrent **en base** : ce point est vérifié sur de vraies fiches au jalon 3 (US-030, US-038).

**US-022 Délégation.** Un directeur crée des comptes de périmètre/rôle inférieurs ou égaux.
CA : tentative d'octroi d'un périmètre ou rôle supérieur refusée ; les comptes créés sont suspendables par leur créateur.

**US-023 Rôle ETABLISSEMENT.** Rôle et périmètre d'un compte lié à un établissement (la **création** du compte est au jalon 6, US-066).
CA : testé avec une cible simulée : le compte ne voit que son établissement ; accès refusé à toute autre ressource ; seuls les champs listés en `03` §3 bis sont modifiables (tentative sur un autre champ refusée). Test réel sur de vraies fiches : US-030.

**US-024 Service de notifications.** Service unique `Notifier` : résolution des destinataires par rôle et périmètre, enregistrement d'une notification par destinataire (clé de traduction + paramètres), centre de notifications dans l'application (liste, non-lus, badge, lien vers l'écran concerné), envoi de courriel asynchrone (Messenger) avec reprises, préférences par type, langue du destinataire.
CA : RG-130 à RG-133 ; testé avec un **périmètre simulé** et le type fictif `NOTIFICATION_TEST` : la notification atteint tous les agents du périmètre et eux seuls ; le même événement s'affiche en français ou en anglais selon le destinataire ; un échec d'envoi de courriel est repris puis journalisé sans bloquer l'action métier ; centre de notifications utilisable à 360 px. Les types réels (`GPS_A_VALIDER`, `DOSSIER_A_VALIDER`…) sont testés de bout en bout dans les stories qui les produisent (US-036, US-044).

**US-025 Délégation de la gestion des référentiels par famille.** (anciennement US-016) Table `delegation_referentiel` ; écrans d'administration des niveaux, options et spécialités **limités à la famille déléguée** pour les directeurs et responsables habilités (par défaut : DEN → famille normal).
CA : RG-111 ; dépend des rôles et périmètres (US-020, US-021) ; un directeur de la DEN ajoute un niveau ou une option de formation normale **sans développeur** ; il ne peut modifier ni un référentiel d'une autre famille ni un code du matricule ; l'activation d'une délégation pour la DESTP ou la DESG est réservée au super-administrateur ; chaque modification est journalisée ; élément utilisé = désactivation, pas suppression.

---
## Jalon 3 — Fiche établissement
**US-030 Création déduite de la direction.** Formulaire d'identité : type déduit (DESG général, DEN normal + branche, DESTP technique/polyvalent), ordres limités au secteur du périmètre, natures techniques multi-choix.
CA : RG-40 à RG-44 ; un agent d'un secteur ne peut choisir un ordre d'un autre secteur. **Tests réels différés des jalons 1 et 2** : les Voters (US-021) et le rôle `ETABLISSEMENT` (US-023) sont vérifiés sur de vraies fiches ; l'initialisation de la séquence (US-017) refuse désormais une valeur inférieure au plus grand `numero_ordre` existant.

**US-031 Localisation dépendante.** Sélecteurs région/département/arrondissement liés (un seul choix d'arrondissement suffit) ; zone ; ville ; chefferie.
CA : RG-30, RG-31 ; recherche d'arrondissement par nom ; région/département affichés automatiquement.

**US-032 Actes.** Création, ouverture, extension (référence, date, pièce) ; contrôles de dates ; historique.
CA : RG-01, RG-02, RG-06 ; un seul acte de création et un d'ouverture ; extensions multiples listées chronologiquement.

**US-033 Fondateur.** Personne physique ou morale (champs conditionnels).
CA : RG-35 ; téléphone/email requis selon la configuration ; raison sociale obligatoire si morale ; rien n'est demandé à un établissement public.

**US-034 Chefs d'établissement.** Ajout d'un nouveau chef avec date de prise de fonction ; chef en cours calculé.
CA : RG-36 ; l'ancien chef reste dans l'historique.

**US-035 Statut.** Défaut « ouvert et fonctionnel » ; changement daté ; raison pour « non fonctionnel » ; « clandestin » non sélectionnable à la création.
CA : RG-20 à RG-22 ; historique visible.

**US-036 Position GPS.** Proposition (établissement) ou saisie (agent) par coordonnées ou carte ; validation par l'agent du périmètre ; historique ; notifications via US-024.
CA : RG-32, RG-33 ; une position `EN_ATTENTE` n'est pas la position courante ; rejet avec motif ; notification `GPS_A_VALIDER` aux agents du périmètre.

**US-037 Pièces jointes.** Téléversement/consultation sécurisés (type MIME réel, taille, empreinte).
CA : RG-92 ; accès soumis au voter ; téléchargement journalisé.

**US-038 Liste de base et fiche.** Liste paginée avec recherche et filtres simples (région, département, arrondissement, ordre, type, sous-système, statut, matricule, nom) et export CSV/Excel filtré par périmètre. *(Étendue par les stories du jalon 7 : catalogue complet de filtres, carte, proximité.)*
CA : recherche < 1 s sur 10 000 lignes ; export respecte le périmètre.

---
## Jalon 4 — Immatriculation, matricule, attestation
**US-040 Workflow du dossier.** États et transitions de `07` avec `symfony/workflow` ; contrôles bloquants avec messages par champ ; barre de progression.
CA : un dossier `INCOMPLET` s'enregistre sans validation ; `A_VALIDER` exige RG-01 à RG-03 ; le statut est porté par `dossier_immatriculation`, `etablissement.statut_dossier` n'en est que le miroir en lecture seule (RG-84).

**US-041 Génération du matricule.** Service transactionnel de `06` (séquence verrouillée, instantané, version).
CA : les 6 cas de `matricule_cases.csv` produisent exactement le matricule attendu ; les **7 cas de refus** (E01–E04 et E06–E08) de `matricule_erreurs.csv` sont refusés sans consommer de numéro ; **le cas E05 (deux validations simultanées) doit réussir** avec deux matricules distincts et deux numéros consécutifs, aucun doublon ; **la génération est refusée tant que la séquence n'est pas initialisée (E07, US-017)** ; refus si `numero_ordre` existe déjà (E08) ; 50 validations concurrentes donnent 50 matricules distincts et consécutifs.

**US-042 Immuabilité.** Triggers + garde applicative + test.
CA : `UPDATE` direct du matricule échoue ; tout champ lié est non modifiable via l'API ; la correction exceptionnelle exige permission et motif et conserve l'historique.

**US-043 Séparation des tâches.** Option : l'agent qui a soumis ne valide pas.
CA : option activable ; sinon un autre validateur du périmètre est requis.

**US-044 Validation et rejet.** Le validateur valide, renvoie (commentaire) ou rejette (motif) ; notifications via US-024.
CA : seules les personnes du périmètre voient les dossiers à valider ; transitions journalisées ; l'agent et les validateurs concernés sont notifiés à chaque transition.

**US-045 Génération de l'attestation Word.** Gabarits par direction/secteur ; balises de `09` ; cases du matricule ; QR ; numéro et date éditables.
CA : le .docx s'ouvre dans Word ; les en-têtes suivent la direction et la sous-direction ; regénérer crée une version ; le numéro saisi est conservé.

**US-046 Suivi, annulation et page de vérification.** Statuts `GENEREE/SIGNEE/REMISE/ANNULEE`, téléversement du scan, annulation avec motif (`attestation.annuler`) ; page publique `/verifier/<jeton>`.
CA : RG-82, RG-83 ; la page n'affiche aucune donnée personnelle ; une attestation annulée est indiquée « annulée » ; jeton invalide donne une page neutre ; limitation de débit active.
---
## Jalon 5 — Import des existants
**US-050 Modèle d'import généré par la plateforme et assistant.** Bouton « Télécharger le modèle » sur l'écran d'import ; génération dynamique (feuilles Instructions, Établissements, Listes, Géographie) avec en-têtes FR/EN, obligatoires signalés, listes déroulantes issues des référentiels, ligne d'exemple, version du modèle ; adaptation au périmètre de l'utilisateur ; envoi du fichier ; correspondance des colonnes.
CA : RG-63 ; un élément ajouté ou désactivé dans un référentiel apparaît (ou disparaît) dans le modèle téléchargé ensuite ; le modèle du directeur DESG privé ne propose que ses types et ordres ; un modèle de version trop ancienne est refusé avec le message « Téléchargez le nouveau modèle » ; en-têtes FR et EN reconnus ; colonnes inconnues signalées ; l'assistant et le modèle sont utilisables et téléchargeables **sur téléphone**.

**US-051 Décodage et contrôle des matricules.** `06` §6 ; marquage conforme/non conforme ; comparaison avec les colonnes.
CA : le décodage des 6 matricules de test est correct ; un matricule non conforme est conservé et signalé.

**US-052 Normalisation et rapprochement.** Encodage, accents, graphies ; alias géographiques ; rapprochement des listes.
CA : « Ã©… » est réparé ; les alias de `alias_geographiques.csv` sont appliqués ; valeur inconnue = erreur de ligne avec propositions.

**US-053 Simulation, exécution, rapport.** Simulation sans écriture ; exécution asynchrone par paquets ; rapport téléchargeable ; reprise.
CA : RG-60 à RG-62 ; ré-exécution sans doublon ; 10 000 lignes en moins de 10 minutes.

**US-054 Initialisation de la séquence par l'import.** Calcul proposé (plus grand numéro d'ordre importé), confirmation, écriture ; la séquence est marquée initialisée ; elle ne peut que **monter** (**super-administrateur uniquement**).
CA : après import, la prochaine validation reçoit max + 1 ; jamais de collision avec un matricule importé ; refus d'abaisser la valeur ; ordre de mise en service de `08` §6 bis documenté dans l'aide d'administration.

---
## Jalon 6 — Profil de l'établissement
**US-026 Mot de passe provisoire.** (complète US-022) Quand le courriel n'arrive pas, donner un mot de passe provisoire au lieu du lien : propre au compte, affiché une seule fois, 72 h, changement imposé à la première connexion. Une invitation qui ne part pas est réessayée.
CA : droits de `03` §6 (cas autorisé et refusé) ; tant que le mot de passe n'est pas changé, le serveur refuse toute autre action ; le nouveau est différent ; expiré, il ne sert plus ; la création est journalisée sans le mot de passe ; le titulaire est notifié.

**US-066 Inscription du compte établissement (page publique).** Parcours en 4 étapes de `14` §3 : identification (matricule, nom, chef en poste, référence d'arrêté d'ouverture), code de vérification au contact enregistré (masqué), création du compte, vérification de l'email.
CA : RG-120 à RG-124 ; public et privé suivent le même parcours ; tout champ erroné donne le **même message générique** ; un établissement `NON_FONCTIONNEL`, `FERME`, `CLANDESTIN` ou sans matricule est refusé avec ce même message ; un seul compte principal ; parcours complet utilisable sur téléphone, en FR et EN.

**US-067 Demandes manuelles de compte.** Formulaire avec justificatif ; file de traitement pour les agents du périmètre ; approbation (lien d'activation à usage unique, 72 h) ou rejet motivé ; expiration à 30 jours ; éligibilité revérifiée à l'approbation et à l'activation.
CA : RG-123 ; un agent d'une autre direction ne voit pas la demande ; l'identité est marquée `MANUEL` ; tout est journalisé.

**US-068 Accès conditionné au statut.** Contrôle du statut à **chaque requête** du compte établissement ; révocation immédiate des sessions lors d'un changement vers un statut non fonctionnel ; refus de la connexion, de la réinitialisation et des modifications ; réactivation automatique au retour du statut ; messages de `14` §5.
CA : RG-125 à RG-127 ; test pour les 4 statuts ; compte existant dont l'établissement devient `FERME` : requête suivante refusée, réinitialisation sans email ; retour à « ouvert et fonctionnel » : accès rétabli ; les agents accèdent toujours à la fiche.

**US-069 Sécurité de l'inscription et gestion par les agents.** Limitation de débit (IP et matricule), protection anti-robot, anti-énumération, alertes après échecs répétés, journalisation des tentatives ; actions d'agent : suspendre, réinitialiser le compte, notification « ré-vérification conseillée » lors d'un changement de chef.
CA : RG-124, RG-128, RG-129 ; 6 tentatives erronées sur un matricule déclenchent un blocage d'une heure et une alerte ; la réinitialisation du mot de passe répond de façon identique pour un compte existant, inexistant ou inéligible.

**US-060 Profil d'immatriculation modifiable.** Régime, mode, cycles, sous-système (avant génération uniquement pour les composantes du matricule ; après, modifiables mais sans effet sur lui).
CA : après validation, un changement de mode n'altère pas le matricule.

**US-061 Classes ouvertes.** Arbre niveaux → options (général) ou spécialités (technique) ; pour le **normal** : niveau et option (facultative), selon les valeurs paramétrées par la DEN ; filtrage selon type, familles de niveaux, sous-système (bilingue = FR + EN), natures.
CA : RG-42, RG-50, RG-51 ; seules les spécialités des natures de l'établissement sont proposées ; retrait d'une nature utilisée refusé ; un établissement du normal peut déclarer un niveau seul tant qu'aucune option n'est configurée ; un niveau ajouté par la DEN apparaît immédiatement dans les classes proposables.

**US-062 Équipements et commodités.** Formulaire dynamique issu de `commodites_profil` et `types_locaux` (présence et nombre) ; rattachement facultatif d'un **atelier à une spécialité** (RG-110).
CA : RG-52 ; « non renseigné » distinct de « non » ; champs conditionnels (type d'électricité si électricité = oui).

**US-063 Logo, couverture, galerie.** Téléversement mobile/desktop, compression côté client, légendes, validation par agent.
CA : RG-34 ; seuls les médias validés sont publics ; refus avec motif.

**US-064 Indicateur de complétude et rappels.** Pourcentage calculé ; notification périodique (US-024, tâche planifiée) tant que < 100 % ; non bloquant.
CA : RG-53 ; rappel envoyé au maximum une fois par semaine par défaut (configurable).

**US-065 Carte de la fiche.** Position validée affichée sur Leaflet dans la fiche de l'établissement. *(La carte du répertoire est traitée au jalon 7, US-094.)*
CA : la position validée courante s'affiche ; une position en attente est signalée distinctement.

---
## Jalon 7 — Consultation, filtres, carte, distances et proximité (`13`)
**US-090 Catalogue des filtres.** Table `champ_filtrable` ; synchronisation automatique avec les référentiels (commodités, types de locaux, spécialités, niveaux, options) ; API `GET /api/filtres/catalogue` (libellés selon la langue).
CA : RG-100 ; ajouter une commodité dans l'administration crée son filtre sans déploiement ; un filtre sur donnée personnelle n'est proposé qu'aux rôles autorisés.

**US-091 Moteur de recherche à filtres.** `POST /api/etablissements/recherche` avec arbre de filtres (OU dans un filtre, ET entre filtres, mode avancé ET/OU/NON) ; périmètre appliqué côté serveur ; tri, pagination.
CA : RG-101, RG-102 ; un arbre invalide ou un champ inconnu est refusé ; tests couvrant au minimum : aire de jeu, infirmerie, bibliothèque, cantine fonctionnelle, atelier de couture (spécialité `COME` ou atelier rattaché), natures techniques « au moins une de / toutes », « non renseigné » vs « non », plage de dates, composantes du matricule, complétude ; recherche < 1 s sur 10 000 lignes.

**US-092 Écran de liste.** Liste mobile first (cartes sur téléphone), tiroir de filtres, chips actifs, compteur, colonnes personnalisables, tri, URL partageable, sélection multiple.
CA : tous les filtres du catalogue sont accessibles ; l'état est restauré depuis l'URL ; utilisable à 360 px.

**US-093 Filtres enregistrés.** Enregistrer, retrouver, supprimer, partager avec son périmètre/sa direction.
CA : un filtre partagé n'élargit jamais les droits de celui qui l'ouvre (le périmètre de l'utilisateur s'applique).

**US-094 Carte du répertoire.** Carte Leaflet avec les mêmes filtres que la liste, clusters, couleurs par secteur/type/statut avec légende, pop-up, chargement par emprise, bouton « Ma position », compteur « sans position validée ».
CA : RG-107 ; seuls les établissements du périmètre apparaissent ; 5 000 points restent fluides ; synchronisation liste ↔ carte.

**US-095 Outils de distance.** Mesure entre deux points (et polyligne), distance entre deux établissements, matrice de distances (2 à 20 établissements) exportable.
CA : RG-104 ; les 5 cas de `referentiels/tests/distances_cases.csv` sont respectés (tolérance 10 m) ; coordonnées saisissables ou pointées.

**US-096 Recherche de proximité.** Centre = établissement, point quelconque ou **ma position** (géolocalisation du navigateur avec consentement) ; rayon réglable (défaut 1 km) ; filtres combinables ; résultats triés par distance sur liste et carte ; compteurs de transparence ; export.
CA : RG-105, RG-107, RG-109 ; point exactement sur le rayon inclus ; établissement sans position non listé mais compté ; la position de l'utilisateur n'est jamais stockée ; fonctionne sur téléphone.

**US-097 Exception de cloisonnement sécurisée.** Résultats hors périmètre réduits aux champs minimaux ; journalisation ; limitation de débit ; export minimal.
CA : RG-106 ; un agent DESG ne reçoit aucun contact, fondateur ni lien de fiche pour un établissement DESTP ; 61 requêtes en une minute → réponse « trop de requêtes » ; chaque requête apparaît dans le journal.

**US-098 Exports CSV/Excel.** Colonnes au choix, en-têtes dans la langue de l'utilisateur, feuille « Critères », UTF-8 avec BOM, export asynchrone au-delà de la limite, journalisation.
CA : RG-103 ; export respectant périmètre et données personnelles ; lien valable 48 h ; ouverture correcte dans Excel (accents).

**US-099 Alerte de proximité dans le dossier.** Vérification automatique à la saisie d'une position ; affichage du nombre et de la liste des voisins ; enregistrement avec le dossier (`verification_proximite`) ; visible du validateur avec commentaire ; relance possible ; option d'exécution obligatoire.
CA : RG-108 ; non bloquante par défaut ; mise en avant des voisins privés de même type et sous-système pour un établissement privé ; « non effectuée » si pas de position.

---
## Jalon 8 — Extensions et transferts
**US-070 Application d'un arrêté d'extension.** Effets selon `type_extension.effet` (cycles, natures, sous-système).
CA : le matricule reste inchangé ; l'historique conserve l'état avant/après.

**US-071 Passage au polyvalent et transfert de direction.** Extension `AJOUT_ENSEIGNEMENT_TECHNIQUE` **saisie par un agent DESTP** (avec pièces et natures techniques) puis **appliquée par un responsable DESTP** : type polyvalent, direction DESTP, `transfert_direction` créé (`initie_par_id`), DESG notifiée.
CA : RG-45 ; avant application, l'établissement reste entièrement sous la DESG (qui voit l'acte en attente) ; après application, la DESTP voit et modifie, la DESG garde la lecture seule ; les natures sont obligatoires à la saisie ; matricule inchangé (type `GS` conservé).

**US-073 Recherche ciblée DESTP (exception B).** Recherche par matricule exact, ou nom + arrondissement, d'un établissement général de la DESG ; résultat minimal ; bouton « Enregistrer une extension technique » ; journalisation et limitation de débit.
CA : `03` exception B ; la recherche ne renvoie que les établissements de type général, de direction courante DESG et de secteur compatible avec le périmètre DESTP ; champs limités à nom, matricule, type, ordre, secteur, sous-système, arrondissement, statut ; aucun autre droit n'est accordé avant l'application ; test : un agent DESTP ne peut ni lire ni modifier la fiche complète, ni voir un établissement technique ou normal.

---
## Jalon 9 — Durcissement et recette
**US-080 Sécurité.** Revue des voters, en-têtes de sécurité, limitation de débit, analyse des dépendances, sauvegarde/restauration testées.
**US-081 Performance.** Jeux de données de 10 000 établissements avec positions ; index ; recherche et listes < 1 s ; requête de rayon < 500 ms.
**US-082 Recette mobile et accessibilité.** Parcours principaux vérifiés sur vrais téléphones (dont Android d'entrée de gamme), en connexion lente simulée ; WCAG AA sur les écrans clés ; budget de performance respecté (`docs/10` §4.2).
**US-083 Documentation d'exploitation.** Installation, déploiement, cron, supervision, sauvegarde, procédure de correction exceptionnelle.
**US-084 Recette.** Scénarios de bout en bout (voir ci-dessous) exécutés et consignés.

### Scénarios de recette de référence
1. *Alpha Academy* : DESG/privé, Okola, laïc, général, bilingue, cours du jour, 1er et 2nd cycles → matricule `5EM2GSBD11` + numéro + année ; attestation Word générée ; scan signé téléversé.
2. *Technique multi-natures* : DESTP/privé, commercial + industriel → code `TE` ; spécialités agricoles non proposées ; ajout de la nature agricole par extension → spécialités agricoles proposées, matricule inchangé.
3. *Combinaison sans règle* : industriel + agricole → validation refusée (code manquant) ; ajout de la règle par le super-administrateur ; validation réussie.
4. *Passage au polyvalent* : un agent DESTP retrouve par matricule un établissement général de la DESG (fiche minimale uniquement), saisit l'extension technique avec les natures ; un responsable DESTP l'applique → l'établissement passe à la DESTP, la DESG est notifiée et garde la lecture seule ; matricule inchangé.
10. *Enseignement normal* : le directeur de la DEN crée un niveau et une option de formation, puis un établissement ENIEG déclare une classe ouverte avec ces valeurs ; le même directeur ne peut pas modifier un référentiel du technique.
11. *Compte établissement* : un établissement public et un privé créent leur compte (matricule, nom, chef, référence d'ouverture, code reçu) ; un agent passe l'établissement à « fermé » → l'accès est refusé immédiatement (session coupée), la création de compte et la réinitialisation sont refusées ; retour à « ouvert et fonctionnel » → l'accès est rétabli ; 6 tentatives erronées sur un matricule → blocage temporaire et alerte ; un établissement sans chef enregistré passe par la demande manuelle.
5. *Cloisonnement* : sous-directeur privé DESG ne voit pas les établissements publics DESG ni ceux de la DESTP.
6. *Import* : le directeur DESG privé télécharge le modèle depuis la plateforme, le renseigne (500 lignes dont 20 anomalies et 5 lignes hors périmètre) → rapport correct ; lignes hors périmètre refusées ; ré-exécution sans doublon ; séquence initialisée par le super-administrateur.
9. *Consultation et proximité* : filtrer les établissements avec « aire de jeu ET infirmerie ET bibliothèque » dans un département, voir le résultat sur la carte, l'exporter en Excel ; lancer une recherche de proximité à 1 km depuis « ma position » sur téléphone ; à la saisie d'une position pour un nouvel établissement privé, l'alerte affiche les voisins, y compris ceux d'une autre direction (champs minimaux), et le validateur voit le résultat.
8. *Bilingue et mobile* : parcours complet d'immatriculation (saisie, soumission, validation GPS) exécuté sur téléphone en français puis en anglais ; aucune clé de traduction affichée en clair ; attestation bilingue dans les deux cas.
7. *GPS et photos* : l'établissement propose une position et des photos ; l'agent valide ; rejet avec motif d'une photo.
