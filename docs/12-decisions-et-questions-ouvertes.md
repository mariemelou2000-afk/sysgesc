# 12 — Décisions prises et questions ouvertes

## A. Décisions validées avec le demandeur
| # | Décision |
|---|---|
| D1 | Cahier des charges **fonctionnel** par modules ; module 1 = immatriculation. |
| D2 | Stack : PHP 8.3, Symfony, MariaDB, React en PWA servie par le même domaine ; hébergement sur serveur. |
| D3 | Localisation : région → département → arrondissement dépendants ; en plus : zone, **ville**, **chefferie** (pas de quartier ni de commune). |
| D4 | Fondateur : **personne physique ou morale** ; coordonnées de groupe pour la personne morale. |
| D5 | Rôles = permissions ; **périmètre** (direction → secteur public/privé → branche) ; délégation par les directions. |
| D6 | Workflow : l'agent saisit, le responsable valide ; matricule et attestation générés à la validation. GPS et photos validables par l'agent. |
| D7 | Matricule : 8 blocs du document officiel ; **immuable** ; lu dans les codes **au moment de la génération** ; codes modifiables par le super-administrateur ; versionnés. |
| D8 | Type d'enseignement normal : branche (normal général / normal technique), direction DEN. |
| D9 | Sous-système et type sont deux champs séparés. |
| D10 | Natures techniques déclarées à l'immatriculation (choix multiple) ; elles **contraignent** les spécialités proposables ; spécialités classées par nature, modifiable. |
| D11 | Toutes les listes de choix du fichier Excel deviennent des tables administrables ; désactivation plutôt que suppression. |
| D12 | Attestation : **Word**, numéro et date modifiables, signée à la main ; QR de vérification. |
| D13 | Passage au polyvalent : direction DESTP ; DESG garde la lecture ; matricule inchangé. |
| D14 | Photos non bloquantes (indicateur + rappel). Écoles publiques : même processus, sous-directions différentes. |
| D15 | Import depuis Excel avec matricules existants conservés. |
| D16 | Le **modèle d'import Excel est fourni par la plateforme** (téléchargeable, généré à partir des référentiels, versionné, adapté au périmètre). L'import est ouvert, **dans leur périmètre**, aux directeurs et responsables ; l'initialisation de la séquence reste au super-administrateur. |
| D17 | Plateforme **entièrement bilingue FR/EN à parité** (interface, API, courriels, import, documents) ; attestation toujours bilingue. |
| D18 | Conception **mobile first** (360 px d'abord) pour tout le module 1. |
| D19 | **Vérification de proximité** : première des deux exceptions au cloisonnement (l'autre : D23) ; toutes directions visibles, champs **minimaux** hors périmètre ; journalisée et limitée en débit. |
| D20 | **Filtres illimités** pilotés par un catalogue extensible (référentiels → filtres automatiques) ; exports CSV/Excel ; filtres enregistrés. |
| D21 | Proximité depuis un établissement, un point quelconque ou **ma position** ; rayon par défaut 1 km ; **alerte non bloquante** à l'immatriculation, enregistrée avec le dossier. |
| D22 | Distances **à vol d'oiseau** au module 1 ; distance routière envisagée plus tard. |
| D23 | **Passage au polyvalent initié par la DESTP** : recherche ciblée sur les établissements généraux de la DESG (fiche minimale) puis saisie et application de l'extension par la DESTP ; deuxième et dernière exception au cloisonnement ; la DESG est notifiée. |
| D24 | **Enseignement normal** : niveaux (années de formation) et options de formation sont des **paramètres** renseignés par la DEN (ou le super-administrateur) via la **délégation de référentiels** ; trois niveaux proposés (1ère à 3ème année), à valider. Le **niveau de recrutement** des élèves n'est **pas** un paramètre du module 1 (il relève de la saisie annuelle). |
| D25 | **Compte établissement en libre-service** avec vérification d'identité (matricule, nom, chef d'établissement en poste, référence d'arrêté d'ouverture, code envoyé au contact enregistré) ; demande manuelle en repli ; **pas de création automatique** ; mêmes règles pour le public et le privé. |
| D26 | L'**accès du compte établissement est conditionné au statut « ouvert et fonctionnel »** (création, connexion, session, réinitialisation), contrôlé à chaque requête ; compte conservé, réactivation automatique au retour du statut. |

## B. Hypothèses prises par défaut (à confirmer ; toutes configurables)
| # | Hypothèse | Impact si faux |
|---|---|---|
| H1 | `numero_rn` = numéro d'ordre du matricule (4526 dans le spécimen) ; `date_rn` = date de validation. | Ajouter un compteur RN distinct (RG-15). |
| H2 | L'année du matricule = année de l'arrêté d'ouverture, corrigeable par le validateur. | Changer la source par défaut. |
| H3 | La séquence est nationale unique, tous types/ordres confondus, démarrant au max importé + 1. | Séquences par type/ordre (`sequence_matricule` à étendre). |
| H4 (tranchée par le demandeur) | Le passage au polyvalent est **initié et appliqué par la DESTP** (exception B, `03`) ; la DESG en est notifiée. | — |
| H5 | Mode de fonctionnement : jour **ou** soir (pas de code pour « les deux »). | Ajouter un code (ex. `M`) dans `mode_fonctionnement`. |
| H6 | Le code du type du polyvalent est `W` (1 caractère). | Modifier `regle_code_type`. |
| H7 | Un seul fondateur courant par établissement. | Table à cardinalité N avec dates. |
| H8 | Séparation des tâches activée par défaut (l'auteur ne valide pas). | Option désactivable. |
| H9 | Niveaux du technique : 1er cycle = années 1 à 4 (FR) / 1 à 4 (EN), 2nd cycle = suite. | Corriger `niveaux.csv`. |
| H11 | Le compte établissement ne modifie que la liste de `03` §3 bis, y compris l'ajout d'un nouveau chef d'établissement (journalisé). | Réserver le chef aux agents. |
| H12 | Chef d'établissement et diplôme du fondateur facultatifs à l'immatriculation. | Les rendre obligatoires (configuration). |
| H13 | Une attestation peut être **annulée** (directeur/super-administrateur) ; pas d'état « suspendu ». | Ajouter l'état voulu. |
| H14 | Enseignement normal : niveaux 1ère à 3ème année proposés ; options/spécialités à renseigner par la DEN. Le niveau de recrutement des élèves ne détermine pas les niveaux de l'établissement. | Ajuster dans les paramètres. |
| H15 | Le **chef d'établissement en poste** enregistré au dossier sert de facteur d'identité ; s'il est absent, demande manuelle. | Ajouter un autre facteur. |
| H16 | La **référence de l'arrêté d'ouverture** sert de second facteur de connaissance (obligatoire à l'immatriculation et à l'import). | Désactiver (`inscription.exiger_reference_ouverture`). |
| H17 | Le code de vérification est envoyé par **email** (SMS si une passerelle existe) au contact enregistré ; sans contact : demande manuelle. | Ajuster les canaux. |
| H18 | **Réactivation automatique** de l'accès au retour du statut « ouvert et fonctionnel ». | Exiger la validation d'un agent (`compte_etablissement.reactivation_auto`). |
| H10 | Emprise GPS du Cameroun : lat 1,6–13,1 ; lon 8,4–16,3. | Ajuster la configuration. |

## C. Questions ouvertes
1. **Longueur du matricule** : le document source annonce 19 caractères alors que les blocs en donnent 16–17. Existe-t-il un bloc non documenté, ou l'en-tête est-il inexact ?
2. **Numéro d'attestation** : règle de numérotation (compteur par direction/année ?) ou saisie libre définitive ?
3. **Libellés officiels** des sous-directions publiques et des unités de la DESTP et de la DEN (en-têtes de l'attestation, FR et EN) ; modèles d'attestation de ces directions.
4. **Classement des spécialités par nature** : liste officielle (en particulier agricole et professionnel).
5. **Découpage des cycles du technique** (années et classes par cycle).
6. **Anomalies de codification** à confirmer : Mayo-Rey (`1D` ou `1I`), Bibemi (`1CB` ou `1CE`), orthographes, rattachement d'Abo ; vérifier toutes les occurrences de la lettre `I`.
7. **Établissements existants** : fichier contenant les matricules actuels (format exact, colonnes, volume).
8. **Matricules non conformes** déjà connus (anciens formats) : règle de traitement spécifique ?
9. **Mode jour et soir simultanés**, **régime mixte** : faut-il un code dans le matricule ?
10. **Hébergement** : SMS (fournisseur), SMTP, stockage des fichiers (quota), politique de sauvegarde.
11. **Page de vérification publique** : données affichées validées par la hiérarchie ?
12. **Alerte « position hors arrondissement »** : souhaitée (nécessite des limites géographiques des arrondissements) ou non ?
13. **Seuil et rayon de proximité** : 1 km par défaut convient-il à tous les contextes (urbain/rural) ? Faut-il un rayon par défaut différent selon la zone ? Qui reçoit l'alerte de voisinage (validateur seul, ou aussi le directeur) ?
14. **Recherche d'un lieu par nom** (géocodage) pour centrer la carte : service externe, hors module 1 ; souhaité ?
15. **Distance par la route** (service d'itinéraire externe) : souhaitée plus tard ?
17. **Saturation de la séquence** : le numéro d'ordre plafonne à 9 999 pour tout le pays ; combien sont déjà utilisés ? Que faire à l'approche de la limite (séquences par région ou par année, numéro à 5 chiffres, autre) ?
18. **Enseignement normal** : niveaux proposés (1ère à 3ème année) à valider par la DEN ; options/spécialités à renseigner par la DEN.
19. **Passage au polyvalent** : décidé (DESTP initie et applique, D23). Reste à confirmer : la DESG doit-elle être simplement **notifiée** (proposé) ou pouvoir **contester** avant l'application ?
20. **Annulation d'attestation** : qui la décide et dans quels cas ?
21. **Inscription des établissements** : les facteurs retenus (matricule, nom, chef en poste, référence d'arrêté d'ouverture, code) sont-ils tous connus des établissements ? Faut-il un facteur supplémentaire (téléphone du chef, par exemple) ?
22. **Contacts enregistrés** : quelle part des établissements importés a un email ou un téléphone et un chef d'établissement dans le fichier ? (détermine la charge de la demande manuelle)
23. **Retour au statut ouvert** : réactivation automatique (proposé) ou validation par un agent ?
16. **Statut de la demande déposée par un établissement** (téléprocédure à terme ?) : hors module 1, à prévoir pour plus tard.

## D. Écarts de transcription déjà identifiés
Voir `referentiels/README.md` (anomalies des scans et du fichier Excel).

## E. Journal des décisions techniques (à compléter par l'agent de développement)
| Date | Décision | Raison | Validée par |
|---|---|---|---|
| 26/12/2026 | Développement en local (WAMP, `sysgesc.local`) puis **hébergement mutualisé** PHP/MariaDB avec cron et triggers ; racine web gérée par `.htaccess`. Écart avec `AGENTS.md` §3 (« serveur dédié ») et `10` §7. | Choix d'hébergement ; React est construit en local et livré dans `public/`, sans Node sur le serveur | Demandeur |
| 26/12/2026 | **Pas de CI distante** : les critères « en CI » (US-001, US-004) se vérifient en local, avant chaque commit, avec `composer lint`, `composer test`, `npm run lint`, `npm run typecheck` et `npm test`. | Développement local | Demandeur |
| 26/12/2026 | Pas de fichier `.env` : valeurs de développement et de test, non secrètes, dans `config/packages/` ; valeurs propres à une machine dans `.env.local`. Sans configuration, l'environnement est `prod`. | Les secrets restent hors du dépôt ; un oubli n'active pas le débogage en ligne | Demandeur |
| 26/12/2026 | Connexion : verrouillage après 5 échecs successifs (5 min), puis 15 et 60 min ; lien de réinitialisation valable 60 min, un seul envoi par compte toutes les 5 min. Configurable (`config/services.yaml`, `config/packages/reset_password.yaml`). | US-002 ne fixait pas ces durées | Demandeur (A4) |
| 26/12/2026 | Déconnexion après 2 h d'inactivité ; mot de passe d'au moins 12 caractères, refusé s'il est facile à deviner ; par adresse IP et par quart d'heure : 50 échecs de connexion, 20 demandes de réinitialisation. | `03` §8 exige « mot de passe fort » et « session expirante » sans valeurs | Demandeur |
| 26/12/2026 | Interface : composants et styles propres au projet, sans bibliothèque externe ; vert foncé **provisoire** `[À CONFIRMER]` (charte du ministère non fournie), modifiable en tête de `frontend/src/styles.css`. Écrans de démonstration de US-006 visibles avec `npm run dev`, absents du build. Tests visuels et d'accessibilité en local (Playwright, axe) : les captures dépendent du poste. | RG-97, budget de 300 Ko, données fictives hors production | Demandeur |
| 26/12/2026 | PWA : pages toujours demandées au réseau, coque en cache utilisée seulement sans réseau ; aucune donnée de l'API gardée sur l'appareil. Page « hors connexion » à l'ouverture sans réseau, simple bandeau si la coupure survient en cours de saisie. Le critère « installable » de US-005 est vérifié par Chrome (Playwright) : Lighthouse n'a plus de catégorie PWA. HTTPS obligatoire en ligne. Icône **provisoire** `[À CONFIRMER]` (logo officiel non fourni). | Postes partagés ; ne jamais perdre une saisie | Demandeur |
| 26/12/2026 | Connexions, refus (avec leur motif) et déconnexions inscrits dans `journal_audit` (actions `CONNEXION`, `CONNEXION_REFUSEE`, `DECONNEXION`). Pour un compte inconnu, l'adresse saisie n'est pas retenue. Session expirée : reconnexion par-dessus l'écran, sans perdre la saisie. | `03` §8 « journalisation des connexions » ; une adresse inconnue est parfois un mot de passe tapé au mauvais endroit | Demandeur |
| 26/12/2026 | Code du matricule d'un **ordre** : partageable entre ordres d'un même secteur, jamais entre public et privé. Unicité stricte pour les autres codes. | Les quatre ordres privés ont le code `2`, ce que `06` §4 bis n'admettait pas | Demandeur |
| 26/12/2026 | Règle de code du type à **signature vide** : vaut quelles que soient les natures, à défaut de combinaison exacte. | Sans cela, aucun polyvalent (au moins une nature, RG-41) n'obtiendrait son code `W` | Demandeur |
| 26/12/2026 | Éléments chargés depuis `referentiels/*.csv` : `code` figé et suppression interdite (`initial`), désactivation possible. Relancer le chargement ajoute les manquants sans écraser les corrections. | Des règles s'appuient sur ces codes ; un élément supprimé reviendrait au chargement suivant | Demandeur |
| 26/12/2026 | Codes déduits : spécialité = acronyme français (`ACC (MKT)` → `ACC_MKT`) ; option = niveau + option (`4EME_ESP`) ; `liste_diverse` : unique dans sa liste. | Codes absents ou répétés dans les CSV | Demandeur |
| 26/12/2026 | Colonne `effet` ajoutée à `types_extension.csv` ; `motif` ajouté à `sequence_matricule`. | `04` et US-017 les demandaient | Demandeur |
| 26/12/2026 | Compteur d'établissements concernés par un changement de code (US-013) : simulé au jalon 1, réel en US-041. | Dépendance absente de la table de `11` | Demandeur |
| 26/12/2026 | `arrondissement.code_matricule` facultatif en base, contrairement à `04` §1 d'origine ; son absence bloque la génération (E02). | Un nouvel arrondissement peut être enregistré avant d'avoir un code ; sinon le cas E02 ne pourrait pas exister | Demandeur |
| 26/12/2026 | Administration des listes (US-012) : une seule ressource API Platform et un seul écran pour les 26 listes, dont les colonnes sont lues dans le modèle Doctrine. « Utilisé » (RG-71) = lié par une relation, détecté automatiquement ; une donnée qui cite un élément **par son code** (ex. `etablissement_commodite.valeur_choix`, jalon 6) doit fournir une `SourceUsage`. Un code du matricule se saisit à l'ajout d'un élément (nouvelle version de codification) et ne se modifie que dans l'écran des codes (US-013). | Une colonne ou une liste ajoutée devient administrable sans nouvel écran | Demandeur |
| 26/12/2026 | Exactement un statut d'établissement « par défaut à la création » : en choisir un autre remplace l'ancien ; le statut par défaut ne peut être ni démarqué, ni désactivé, ni supprimé. | RG-20 suppose un seul statut par défaut | Demandeur |
| 26/12/2026 | Codes du matricule (US-013) : chaque changement crée une version, avec un motif facultatif ; un code se corrige ou se complète, mais ne se vide pas. Un code d'arrondissement ou de département qui ne commence pas par celui de son parent est **signalé, jamais refusé**, et changer le code d'un parent ne change pas ceux de ses enfants. | `06` §4 bis ne précise pas ces cas ; `referentiels/README.md` (point 5) admet des écarts | Demandeur |
| 26/12/2026 | Règles de code du type (US-015) : la règle générale d'un type à natures doit être **demandée explicitement** ; ne cocher aucune nature est refusé. Une règle ajoutée ne se supprime pas (seul son code se corrige). Les combinaisons sans règle ne comptent que les types et natures actifs. | Un oubli créerait un code valable pour toutes les combinaisons et annulerait le blocage de RG-14 ; `11` ne prévoit pas la suppression | Demandeur |
| 26/12/2026 | Classement des spécialités (US-014) : ajout ou retrait de natures sur une sélection ; une spécialité masquée par la recherche n'est jamais modifiée. Export CSV de toute la table (point-virgule, UTF-8, formules neutralisées), inscrit dans `journal_audit` (action `EXPORT`, RG-103). La case « à vérifier » ne change pas toute seule. Retirer une nature à une spécialité déjà déclarée en classe ouverte : contrôle à prévoir au jalon 6 (RG-42). | `11` ne précise pas ces points | Demandeur |
| 26/12/2026 | Séquence du matricule (US-017) : la valeur saisie est le **dernier numéro déjà attribué** (0 si aucun) ; le super-administrateur peut la **relever** à nouveau après l'initialisation, avec motif et confirmation. La base refuse aussi de l'abaisser, de l'avancer avant l'initialisation ou de supprimer la ligne. | RG-13 : la valeur ne peut que monter ; `11` ne dit pas si l'écran reste utilisable après l'initialisation | Demandeur |
| 27/12/2026 | Revue du jalon 1 : « Exige une nature technique » ne se modifie plus sur un type qui a des règles de code ; les changements de codes se font l'un après l'autre, sous le verrou de la ligne `sequence_matricule` (le même que la génération du matricule, `06` §4). | Sa règle simple deviendrait générale et annulerait RG-14 ; deux changements simultanés s'interbloquaient ou journalisaient une ancienne valeur fausse | Demandeur |
| 27/12/2026 | Délégation (US-022) : un **directeur** accorde un rang inférieur ou égal au sien, un **responsable** un rang **strictement inférieur** (`app.delegation.rang_egal`). Chaque ligne de périmètre accordée doit tenir dans **une** ligne du créateur ; le global lecture ne permet d'accorder que le global lecture. Le rôle SUPER_ADMIN ne s'accorde jamais à l'écran (commande console seulement), le rôle ETABLISSEMENT non plus (RG-120). | `03` §2 dit « rang inférieur », `03` §6 « inférieur ou égal » | Demandeur |
| 27/12/2026 | Nouveau compte : **lien d'invitation par courriel, valable 7 jours**, pour choisir son mot de passe ; aucun mot de passe n'est connu de l'administrateur. Réinitialiser un compte remplace son mot de passe, coupe ses sessions et envoie un nouveau lien. | La spécification ne disait pas comment le premier mot de passe est donné | Demandeur |
| 27/12/2026 | Permissions « selon config » de `03` §3 : réglages globaux `app.permissions.*`. Données personnelles pour CONSULTATION : **non** par défaut ; import pour directeurs et responsables : **oui** par défaut. Délégation par un responsable : réglage par compte (`peut_deleguer`). | `03` ne fixait ni la portée ni la valeur par défaut | Demandeur |
| 27/12/2026 | Un compte se **suspend** (temporaire, motif obligatoire, `suspendu_manuellement`) ou se **désactive** (`actif` = faux, tient lieu de suppression) ; il n'est jamais effacé. | Le journal d'audit et les dossiers citent les comptes | Demandeur |
| 27/12/2026 | Délégation des référentiels (US-025) : toutes les spécialités relèvent de la famille **TECHNIQUE** ; leur reclassement massif et leur export restent au super-administrateur. | Une spécialité n'a pas de famille dans `04` | Demandeur |
| 27/12/2026 | `utilisateur.etablissement_id` est créé sans clé étrangère ; elle sera ajoutée avec la table `etablissement` (US-030). Unités organisationnelles livrées vides (libellés officiels attendus, question C3). | Dépendance entre jalons ; aucun libellé inventé | Demandeur |
| 27/12/2026 | Notifications (US-024) : destinataires = comptes actifs qui ont la permission requise sur la cible ; un super-administrateur ne reçoit que les types qui lui sont destinés. Courriel : trois reprises (1, 5 et 30 min), puis échec inscrit dans la notification et le journal technique. Envoi par cron (Messenger, transport Doctrine). | RG-130 à RG-132 ne précisent pas ces points ; hébergement mutualisé | Demandeur |
| 27/12/2026 | Délégation (US-022) : lever une suspension ou réactiver un compte exige de pouvoir accorder **tous** ses droits actuels. Le créateur peut donc suspendre un compte élargi par un autre, mais pas le rétablir. | Rendre l'accès revient à accorder de nouveau ces droits ; `03` §6 ne parle que de suspendre et de réinitialiser | Demandeur |
| 27/12/2026 | Délégation (US-022) : un directeur peut lever une suspension posée par le super-administrateur, sur un compte qu'il a le droit de modifier. | `03` §6 ne distingue pas l'auteur de la suspension ; le journal d'audit le conserve | Demandeur |
| 27/12/2026 | Un compte que l'utilisateur ne gère pas répond « introuvable » (404), et non « refusé » (403). | Ne pas révéler l'existence d'un compte hors périmètre | Demandeur |
| 27/12/2026 | La table `notification` (`04` §5) reçoit une colonne `affichee` : faux si le destinataire ne veut que le courriel. | La ligne reste nécessaire pour suivre l'envoi et ses reprises | Demandeur |
| 27/12/2026 | Les notifications ne sont pas inscrites dans le journal d'audit ; les préférences le sont. | L'action annoncée y est déjà (RG-90) | Demandeur |
| 27/12/2026 | Délégation des référentiels (US-025) : elle vaut pour toute la direction, même si le périmètre du compte est limité à un secteur ou à une branche. | Les niveaux, options et spécialités sont communs aux secteurs et aux branches | Demandeur |
| 27/12/2026 | Délégation (US-022) : l'adresse d'un compte déjà utilisé (au moins une connexion) ne se change que par un super-administrateur ; l'ancienne adresse est prévenue par courriel à chaque changement. Une adresse déjà prise est refusée par un message neutre. | Changer l'adresse puis réinitialiser le mot de passe permettait d'agir au nom d'un autre compte ; ne pas révéler l'existence d'un compte hors périmètre | Demandeur |
| 27/12/2026 | Fiche établissement (US-030) : arrondissement, sous-système, cycles, mode et régime peuvent rester **vides en base** ; ils deviennent obligatoires à la soumission (US-040). Écart avec les `*` de `04` §4. | RG-05 : un dossier incomplet s'enregistre, étape par étape (`07` §3) | Demandeur |
| 27/12/2026 | Contacts, sous-système, cycles, mode, régime, titre de propriété et superficie se saisissent dès US-030 ; US-060 garde les règles d'après validation. | Aucune story ne les couvrait avant le jalon 4, qui en a besoin | Demandeur |
| 27/12/2026 | `etablissement.statut_dossier` vaut `BROUILLON` et ne se modifie pas au jalon 3 ; la table `dossier_immatriculation` et la barre « ce qui manque » arrivent avec US-040. `matricule` et `numero_ordre` existent, vides, sans écriture par l'API ; l'instantané, la version de codification et les triggers arrivent au jalon 4. | Dépendance entre jalons (RG-84) | Demandeur |
| 27/12/2026 | Le compte établissement voit **ses contacts et ses chefs**, jamais le fondateur ni les pièces. | `03` §3 lui refuse les données personnelles, mais §3 bis lui fait modifier ces deux rubriques | Demandeur |
| 27/12/2026 | Lire une pièce exige `etablissement.voir` **et** `donnees_personnelles.voir` : CONSULTATION ne les ouvre pas par défaut. | Diplôme et demande contiennent des données personnelles ; `03` ne précisait pas ce droit | Demandeur |
| 27/12/2026 | Fondateur (US-033) : téléphone et courriel **facultatifs** par défaut (deux réglages). Celui d'un établissement public se saisit comme personne morale. `[À CONFIRMER]` | US-033 renvoie à la configuration sans donner de valeur | Demandeur |
| 27/12/2026 | `piece_jointe` porte **`etablissement_id`** (clé étrangère) au lieu de `entite_type` et `entite_id` ; un acte cite sa pièce par `piece_jointe_id`. Écart avec `04` §4. | Contrôle d'accès direct et intégrité garantie par la base | Demandeur |
| 27/12/2026 | Export de la liste (US-038) : CSV sans limite, Excel jusqu'à 5 000 lignes (réglable), sans donnée personnelle ; l'export asynchrone arrive avec US-098. | Mémoire limitée en hébergement mutualisé | Demandeur |
| 27/12/2026 | Statut (US-035) : à la création, l'agent choisit parmi les statuts autorisés, avec sa date (aujourd'hui par défaut) ; un changement n'est ni futur, ni antérieur au précédent. | RG-20 à RG-22 ne fixent pas la date de départ | Demandeur |
| 27/12/2026 | Position GPS (US-036) : une nouvelle proposition remplace celle qui attend ; l'auteur est prévenu de la validation ou du rejet. Pas d'alerte « hors arrondissement » (question 12). | RG-32 ne traite pas deux propositions successives | Demandeur |
| 27/12/2026 | Extensions (US-032) : enregistrées **sans effet** jusqu'au jalon 8 ; `AJOUT_ENSEIGNEMENT_TECHNIQUE` est refusé jusqu'à US-071. | RG-45 : saisie réservée à la DESTP, avec les natures | Demandeur |
| 27/12/2026 | Nom déjà présent dans l'arrondissement : avertissement limité au périmètre de l'utilisateur. Un agent corrige un chef d'établissement mais ne le supprime pas. Aucun écran ne supprime une fiche. | Ne rien révéler hors périmètre (AGENTS.md §4.11) ; `11` ne prévoit pas ces suppressions | Demandeur |
| 27/12/2026 | Bibliothèques ajoutées au jalon 3 : `phpoffice/phpspreadsheet` (export Excel, déjà prévue pour l'import), `phpstan/phpdoc-parser` et `phpdocumentor/type-resolver` (listes d'objets dans les saisies de l'API), `leaflet` et `@types/leaflet` (carte). | PhpSpreadsheet et Leaflet sont dans la stack (AGENTS.md §3) ; sans les deux autres, une liste d'actes ou de chefs n'est pas lue correctement | Demandeur |
| 27/12/2026 | Pièces jointes (US-037) : un fichier remplacé est **conservé** dans le stockage et aucune pièce ne se supprime. Les images sont réécrites, réduites à 2 500 px sur leur plus grand côté (réglable). | RG-92 ne traite ni le remplacement ni la suppression ; un document A4 reste lisible | Demandeur |
| 27/12/2026 | Actes (US-032) et fondateur (US-033) : une fois enregistrés, ils se corrigent mais ne s'effacent pas. Le sexe et la profession du fondateur sont **facultatifs**. | `11` ne prévoit pas ces suppressions ; ne pas bloquer la saisie d'un dossier ancien | Demandeur |
| 27/12/2026 | Chefs d'établissement (US-034) : une date de prise de fonction **future** est acceptée ; le chef devient « en fonction » ce jour-là, sans autre saisie. | RG-36 ne traite pas une nomination enregistrée à l'avance | Demandeur |
| 27/12/2026 | Le compte établissement n'a pas accès à la **liste** des établissements (US-038) : il ouvre seulement sa propre fiche. | Compte lié à un seul établissement (`03` §2) | Demandeur |
| 27/12/2026 | Position GPS (US-036) : si un agent valide des coordonnées identiques à celles qui attendent, c'est la proposition elle-même qui est validée. L'**historique** des positions est réservé aux comptes qui peuvent en proposer ou en valider ; les autres ne voient que la position validée. | Éviter une position en double ; les propositions et les motifs de rejet sont des échanges de travail | Demandeur |
| 27/12/2026 | Premier statut (US-035) : au retour sur l'étape « Identité » de la création, il se **corrige** et la correction **remplace** la ligne de l'historique ; l'ancienne valeur reste dans `journal_audit`. Dès qu'un second statut est historisé, cette correction est refusée (409) : seul un changement daté convient. | RG-22 : corriger une erreur de saisie n'est pas un changement de statut ; un historique réel ne se réécrit pas | Demandeur |
| 27/12/2026 | Extension datée d'avant l'arrêté de création (US-032) : **avertissement sans blocage**. Affiché pendant la saisie et sur la fiche. | RG-06 n'en parle pas ; des arrêtés anciens peuvent être mal datés | Demandeur |
| 27/12/2026 | Sexe (`F`/`M`) et type de personne (`PHYSIQUE`/`MORALE`) du fondateur : valeurs **fixées dans le code**, exception à `AGENTS.md` §4.1 limitée à ces deux listes ; libellés traduits. | Le type de personne commande les champs affichés ; la liste des sexes n'a pas vocation à changer | Demandeur |
| 27/12/2026 | Suppression d'une fiche créée par erreur : **logique** (`supprime_le`, `04`), possible seulement **sans matricule**, inscrite dans l'audit. Droit `etablissement.supprimer` : responsable et directeur, dans leur périmètre, et super-administrateur. La fiche reste en base mais disparaît de tous les écrans ; aucun écran ne la rétablit. | Doublons et erreurs de saisie ; un matricule est définitif | Demandeur |
| 27/12/2026 | Étapes de création : l'ordre livré est gardé (position GPS et chefs d'établissement en étapes séparées, adresse avec les contacts) ; `07` §3 corrigé en conséquence. Le récapitulatif vient au jalon 4. | Étapes plus courtes sur téléphone (RG-97) | Demandeur |
| 27/12/2026 | Modifications simultanées d'une fiche : si une **rubrique** a changé depuis son affichage, l'enregistrement est **refusé** (409) avec un message ; il faut recharger la page et refaire la saisie. Deux rubriques différentes ne se gênent pas. L'écran renvoie l'empreinte de la rubrique affichée (en-tête `X-Empreinte`, facultatif : sans lui, pas de comparaison). Hors de ce contrôle : la position GPS, qui a son propre circuit, et les pièces jointes. | La dernière saisie écrasait la précédente sans avertissement | Demandeur |
| 27/12/2026 | Dossier (US-040) : un seul dossier par établissement au module 1. En `A_VALIDER`, `REJETE` : la fiche est **verrouillée** pour tous, sauf la validation de la position GPS. Pour la corriger, le validateur la renvoie ; un dossier rejeté doit d'abord être rouvert (`REJETE` → `INCOMPLET`). | Une fiche ne doit pas changer après relecture par le validateur ; `07` n'en parlait pas | Demandeur |
| 27/12/2026 | Codes manquants (E01, E02) : signalés dès la soumission, sans la bloquer ; ils ne bloquent que la validation. | RG-14 ne vise que la génération ; l'agent ne peut pas corriger un code | Demandeur |
| 27/12/2026 | Année du matricule : de 1900 à l'année suivante. Avant 1900, aucun code n'existe (`06` §2) : refus avec un message. | La formule donnerait un nombre négatif | Demandeur |
| 27/12/2026 | Génération (US-041) : la séquence puis la fiche sont verrouillées **avant** toute lecture, contrairement à l'ordre de `06` §4 ; le numéro n'est écrit qu'à la fin. | Ne jamais lire un code en cours de modification ; un refus ne consomme toujours aucun numéro. L'inverse échouerait avec les versions de MariaDB postérieures à 11.6, plus strictes | Demandeur |
| 27/12/2026 | Correction exceptionnelle du matricule (US-042) : le super-administrateur corrige d'abord la fiche, puis fait **recalculer** le matricule, avec le **même numéro d'ordre**, un aperçu et un motif. | `04` §6 ne disait pas d'où vient le nouveau matricule ; aucune saisie libre | Demandeur |
| 27/12/2026 | Trigger d'immuabilité **toujours actif**, même pendant une correction : il n'accepte que le changement déjà inscrit dans `matricule_historique`. Écart avec `04` §6, qui le désactivait. | MariaDB valide aussitôt un `DROP TRIGGER` : la protection tombait pour tous, hors transaction | Demandeur |
| 27/12/2026 | Séparation des tâches (US-043) : elle vise la personne qui a **soumis** le dossier, super-administrateur compris (`app.immatriculation.separation_des_taches`, activé). | H8 parlait de l'auteur, US-043 de l'agent qui a soumis | Demandeur |
| 28/12/2026 | Notifications du dossier (US-044) : la soumission prévient les validateurs du périmètre ; la validation, le renvoi et le rejet préviennent l'agent qui a soumis et les **autres** validateurs. La mise en attente, la reprise et la réouverture n'envoient rien. L'auteur de l'action n'est jamais prévenu. | Avant la soumission, aucun validateur n'est concerné | Hypothèse, à confirmer |
| 27/12/2026 | Attestation (US-045, US-046) : avant signature, régénérer crée une **version** avec le même QR code (table `attestation_version`, ajoutée à `04`) ; après signature, remise ou annulation, c'est une **nouvelle attestation** avec un nouveau QR code, et l'ancienne reste valide sauf si elle est annulée. | `09` §5 et §6 ne disaient pas quand le jeton change | Demandeur |
| 27/12/2026 | Gabarit d'attestation **provisoire** `[À CONFIRMER]`, limité aux textes cités dans `09`, en attendant le spécimen officiel. Un en-tête sans libellé d'unité est signalé avant la génération. | Le spécimen n'est pas dans le dépôt ; aucun texte officiel inventé (question C3) | Demandeur |
| 27/12/2026 | Page de vérification : nom, matricule, direction, statut du dossier, date du RN et état de l'attestation. | Réunion de RG-82 et de `09` §4, qui diffèrent | Demandeur |
| 27/12/2026 | Reportés : test aller-retour génération → décodage (US-051, jalon 5) ; courriel invitant l'établissement à créer son compte (`07` §5, jalon 6) ; alerte de proximité du validateur (US-099, jalon 7). | Dépendances absentes de la table de `11` | Demandeur |
| 27/12/2026 | Bibliothèques du jalon 4 : `symfony/workflow`, `phpoffice/phpword`, `endroid/qr-code` 6.0 ; `symfony/process` pour les tests. `composer test` répartit les fichiers sur plusieurs bases (`sysgesc_test`, `sysgesc_test_2`…). | Déjà prévues par AGENTS.md §3 ; suite cinq fois plus rapide | Demandeur |

## F. Revue critique externe du 19/12/2026 (analyse par un autre assistant IA)
Chaque point a été **vérifié contre les fichiers** avant correction.
| Point signalé | Verdict | Traitement |
|---|---|---|
| TypeScript vs JavaScript (US-001) | **Partiellement fondé** : US-001 ne parle pas de JavaScript mais ne précisait pas TypeScript | US-001 précise TypeScript strict ; AGENTS.md aussi |
| Droit de l'AGENT sur l'attestation | **Fondé** | AGENT peut générer/suivre ; `attestation.annuler` ajouté (`03`) |
| Saisie vs application des extensions | **Fondé** | `acte.saisir` / `acte.appliquer` (`03`, `07`) |
| Référence RG-40 erronée | **Fondé** | corrigée en RG-42 (`04`) |
| Champs minimaux de proximité dans `04` | **Fondé** | `sous_systeme`, latitude, longitude ajoutés |
| API Platform absent d'AGENTS.md | **Fondé** | retenu par défaut, ajouté (`AGENTS.md`, `10`) |
| `statut_dossier` en double | **Fondé** | source de vérité = `dossier_immatriculation.statut`, miroir en lecture seule (RG-84) |
| `titre_propriete`/`superficie_m2` en double | **Fondé** | retirés de `commodites_profil.csv` ; colonnes d'`etablissement` seules sources |
| Champs modifiables par le compte établissement | **Fondé** | liste limitative (`03` §3 bis) |
| Passage au polyvalent vs règle d'écriture | **Fondé** | Arbitré par le demandeur : la **DESTP** initie et applique ; exception B strictement limitée (`03`, RG-45) ; question restante n° 19 (notification ou contestation) |
| Table `niveau` sans FK ni niveaux du normal | **Fondé** | `famille_niveau` + `type_enseignement_famille` ; normal signalé « à définir » (question 18) |
| État « suspendu » inexistant | **Fondé** | remplacé par « annulée » (RG-83) |
| Chef d'établissement et diplôme dans RG-01/RG-03 | **Fondé** (ambiguïté) | précisés : facultatifs par défaut |
| Périmètre du compteur de transparence | **Fondé** | arrondissement **et** département affichés ; règle pour point libre (RG-107) |
| Libellés EN manquants | **Fondé** (et plus large : 4 fichiers) | colonne `libelle_en` ajoutée, traductions à valider |
| Points `[À CONFIRMER]` hérités | **Déjà documentés** ; la capacité de séquence manquait de mitigation | alerte à 9 000, question 17 (RG-13 bis, `06` §4 ter) |
| Numérotation du backlog | **Fondé mais cosmétique** | US-005/006 remis en ordre ; note sur les identifiants |

## G. Notes pour les modules suivants
- **Saisie annuelle, enseignement normal** : le **niveau de recrutement des élèves** détermine leur année d'entrée et la durée de leur formation : recrutés au **BEPC**, ils entrent en **1ère année** et font **3 ans** ; recrutés avec le **probatoire** ou le **baccalauréat**, ils entrent en **2ème année** et font **2 ans**. Cette information est une donnée **d'élèves** (effectifs par niveau et par niveau de recrutement) ; elle **n'influence pas** les niveaux offerts par l'établissement et n'entre donc pas dans le module 1.

## H. Retours de l'agent de développement (Claude Code, jalon 0)
| Point signalé | Verdict | Traitement |
|---|---|---|
| Risque de doublon de matricule : génération au jalon 4, initialisation de la séquence au jalon 5 | **Fondé** | Séquence **non initialisée** par défaut : génération refusée (E07) ; écran d'initialisation manuelle dès le jalon 1 (US-017) ; la séquence ne peut que monter ; unicité de `numero_ordre` en second garde-fou (E08) ; ordre de mise en service documenté (`06` §4 quater, `08` §6 bis) |
| Notifications demandées (US-036, US-044) sans story qui construise le mécanisme | **Fondé** | US-024 « Service de notifications » ajoutée au jalon 2 ; règles RG-130 à RG-133 ; table `notification` détaillée ; dépendances indiquées dans US-036, US-044, US-064 |
| RG-01 omet la branche (RG-44) et les natures techniques (RG-41) | **Fondé** | RG-01 complétée (branche pour le normal, au moins une nature pour le technique et le polyvalent) ; garde de transition du workflow alignée |
| US-017 (jalon 1) dépend du rôle super-administrateur (jalon 2) et des `numero_ordre` des établissements (jalon 3) | **Fondé** (et plus large : tous les écrans d'administration du jalon 1 avaient la même dépendance) | US-007 (jalon 0) : compte super-administrateur par commande console et garde minimale `/api/admin/**` ; contrôle contre `numero_ordre` déplacé au jalon 3 (US-030) ; **table « Dépendances entre jalons et tests différés »** en tête de `11` |
| US-024 (jalon 2) : critère `GPS_A_VALIDER` sans établissements | **Fondé** | Test avec périmètre simulé et type fictif `NOTIFICATION_TEST` ; test réel de bout en bout dans US-036 et US-044 |
| US-041 se contredit : « E01 à E08 refusés » alors que E05 doit réussir | **Fondé** | CA corrigé : 7 refus (E01–E04, E06–E08) et E05 en succès sous concurrence ; colonne `issue` (`REFUS`/`SUCCES`) ajoutée à `matricule_erreurs.csv` |
| *(trouvé en plus)* US-016 (jalon 1) exigeait des directeurs et responsables (jalon 2) ; US-021 et US-023 (jalon 2) exigeaient des établissements (jalon 3) | **Même défaut** | US-016 déplacée au jalon 2 et renumérotée **US-025** ; US-021 et US-023 testées sur cibles simulées, tests réels différés (table de `11`) |
