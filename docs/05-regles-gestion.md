# 05 — Règles de gestion

Source de vérité métier. Chaque règle a un identifiant `RG-xx` référencé dans les stories et les tests.

## A. Immatriculation et actes
- **RG-01** Un établissement ne peut recevoir un matricule que si le dossier contient : **référence et date de l'arrêté de création**, **référence et date de l'arrêté d'ouverture**, et tous les champs obligatoires de la fiche et du profil d'immatriculation (nom, ordre, type, sous-système, cycles, mode, régime, arrondissement, et **fondateur pour un établissement privé seulement**, RG-35), ainsi que, **selon le type**, la **branche** (type normal, RG-44) et **au moins une nature technique** (types technique et polyvalent, RG-41). Le **chef d'établissement** et le **diplôme du fondateur** ne sont **pas** obligatoires à l'immatriculation ; ils comptent dans l'indicateur de complétude.
- **RG-02** La transformation/extension est **facultative** à l'immatriculation. Si renseignée, référence et date sont obligatoires ensemble.
- **RG-03** Les pièces **arrêté de création** et **arrêté d'ouverture** sont téléversées (PDF/image) ; leur absence bloque la validation (configurable par `type_piece.obligatoire_validation`). La **demande d'immatriculation** est **facultative** : un établissement qui a ses deux arrêtés doit être immatriculé, qu'il l'ait demandé ou non. Le **diplôme du fondateur** est facultatif par défaut (`obligatoire_validation = non`), modifiable par configuration.
- **RG-04** À tout moment de sa vie, un établissement peut recevoir des **arrêtés d'extension**. Chaque extension est enregistrée avec référence, date, type et pièce ; ses effets automatiques sont définis par `type_extension.effet`.
- **RG-05** L'enregistrement d'un dossier (brouillon ou incomplet) est possible **sans** générer le matricule. La génération intervient à la **validation** (`07`).
- **RG-06** La date de création précède ou égale la date d'ouverture ; les dates futures sont refusées. Une date d'ouverture antérieure à la date de création déclenche un blocage.

## B. Matricule
- **RG-10** Le matricule est généré **une fois**, à la validation, selon `06`. Il est ensuite **immuable**, même si les données de l'établissement évoluent (extension, changement de direction, de statut, de nom, etc.). Seule exception : la correction d'une **erreur d'attribution** par le super-administrateur (`06` §5), possible **seulement avant le dépôt de l'attestation signée**. Dès qu'un scan signé est déposé, le matricule ne change **plus jamais**, même faux, même si l'attestation est annulée ensuite.
- **RG-11** L'algorithme lit les codes **au moment de la génération** ; modifier un code du référentiel ne change jamais un matricule existant.
- **RG-12** Les matricules importés sont conservés tels quels, même non conformes ; ils sont marqués `matricule_conforme = faux` et signalés.
- **RG-13** Le numéro d'ordre est une séquence **nationale unique** (0001 à 9999), tous types et ordres confondus. Au premier import, la séquence démarre à (plus grand numéro d'ordre des matricules conformes importés) + 1 ; si l'import ne permet pas de la déterminer, l'administrateur la fixe. La séquence est **non initialisée** à l'installation : tant qu'elle ne l'est pas, **aucun matricule ne peut être généré** (erreur E07). Elle est initialisée soit par l'import (valeur = plus grand numéro d'ordre importé), soit manuellement par le super-administrateur (installation sans données héritées : valeur et confirmation explicites). Une initialisation ou un import ne peut que **relever** la valeur, jamais l'abaisser. Une contrainte d'unicité sur `numero_ordre` sert de second garde-fou (E08).
- **RG-13 bis** La séquence nationale a une capacité de **9 999**. Une alerte est envoyée au super-administrateur à un seuil configurable (`sequence.seuil_alerte`, défaut 9 000) ; à 9 999 la génération est refusée (E03). La stratégie à adopter est une question ouverte (`12`).
- **RG-14** Si un code requis est absent (arrondissement, combinaison de natures sans règle, etc.), la validation est **refusée** avec un message précis et **aucun numéro d'ordre n'est consommé**.
- **RG-15** `numero_rn` = numéro d'ordre généré ; `date_rn` = date de validation (modifiable jusqu'à la première attestation ; ensuite, une autre valeur est **refusée**). `[À CONFIRMER]`

## C. Statut de l'établissement
- **RG-20** À la création, le statut est **« ouvert et fonctionnel »** par défaut. « Clandestin » n'est pas sélectionnable à la création.
- **RG-21** « Non fonctionnel » exige une **raison** (liste ; « autres » exige un texte).
- **RG-22** Chaque changement de statut est daté et historisé ; la date de changement est obligatoire.

## D. Localisation et GPS
- **RG-30** Région, département et arrondissement sont **dépendants** : choisir l'arrondissement suffit ; en choisissant un département, la liste des arrondissements est filtrée, etc.
- **RG-31** Champs : zone (urbaine/rurale), **ville**, **chefferie** (aide : « chefferie de 3e degré ou quartier »).
- **RG-32** Une position GPS proposée par l'établissement est `EN_ATTENTE` jusqu'à validation par un agent/responsable du périmètre. Un agent habilité peut saisir lui-même une position (coordonnées ou carte) et la valider.
- **RG-33** Validation des coordonnées : latitude entre 1,6° et 13,1° N, longitude entre 8,4° et 16,3° E (emprise du Cameroun, configurable) ; hors emprise : refus. Alerte si la position est hors de l'arrondissement connu (non bloquant, `[À CONFIRMER]`).
- **RG-34** Les **photos** doivent être validées (par un agent après consultation ou descente) avant diffusion hors du personnel habilité.

## E. Fondateur et chef d'établissement
- **RG-35** Un établissement **public** est créé par l'État : il n'a **pas de fondateur** et ne dépose **pas de demande** d'immatriculation. Ni le fondateur, ni son diplôme, ni la demande ne lui sont jamais réclamés, même si ces pièces sont rendues obligatoires. Pour un établissement **privé**, le fondateur est une **personne physique** (nom, sexe, profession) ou **morale** (raison sociale, représentant) ; pour une personne morale, téléphone et email sont ceux du groupe.
- **RG-36** Le chef d'établissement est historisé ; le chef **en cours** est celui de la prise de fonction la plus récente. Deux chefs ne peuvent avoir la même date de prise de fonction.

## F. Types, natures, direction
- **RG-40** Le type d'enseignement détermine la direction : général → DESG ; technique et polyvalent → DESTP ; normal → DEN. À la création, le type est déduit de la direction de l'utilisateur (DESTP choisit entre technique et polyvalent).
- **RG-41** Pour un établissement **technique ou polyvalent**, l'agent choisit **une ou plusieurs natures techniques** (commercial, industriel, professionnel, agricole). Au moins une est obligatoire.
- **RG-42** Chaque **spécialité** est rattachée à une ou plusieurs natures (table administrable). Un établissement ne peut déclarer comme classe ouverte **que** les spécialités appartenant à l'une de ses natures. Les spécialités d'autres natures ne sont pas proposées.
- **RG-43** Une **extension** peut ajouter des natures ; cela débloque les spécialités correspondantes. Retirer une nature utilisée par des classes ouvertes est refusé tant que ces classes existent.
- **RG-44** Pour le type **normal**, la **branche** (normal général / normal technique) est obligatoire ; la direction reste la DEN.
- **RG-45** **Passage au polyvalent (initié par la DESTP)** : une extension de type `AJOUT_ENSEIGNEMENT_TECHNIQUE` est **saisie par un agent DESTP** sur un établissement général de la DESG (exception B, `03`), avec ses pièces et les **natures techniques** (obligatoires), puis **appliquée par un responsable DESTP**. L'application change `type_enseignement` en polyvalent, `direction_courante` en DESTP (transfert historisé, `initie_par_id`). Avant application, l'établissement reste intégralement sous la DESG, qui voit l'acte en attente et est notifiée (information, sans veto `[À CONFIRMER]`). Après, seule la DESTP modifie ; la DESG garde la **lecture seule**. Le matricule ne change pas (type `GS` conservé). Aucun autre droit d'écriture n'est accordé à la DESTP avant application.
- **RG-46** Le **sous-système** et le **type** sont deux champs distincts, jamais fusionnés. Si besoin d'afficher l'ancienne combinaison (ex. « Polyvalent bilingue »), elle est reconstituée à l'affichage.

## G. Profil et classes ouvertes
- **RG-50** L'établissement renseigne ses classes ouvertes : niveaux (selon les **familles de niveaux** liées à son type par `type_enseignement_famille` et son sous-système), puis options (général) ou spécialités (technique). Un établissement **bilingue** reçoit les niveaux francophones et anglophones ; un **polyvalent** reçoit ceux des familles général et technique. Pour le type **normal**, les niveaux (années de formation) et les options de formation sont des **paramètres** renseignés par la DEN ou le super-administrateur (RG-111) ; une classe ouverte du normal combine un niveau et une option (facultative). Tant qu'aucune option n'existe, le niveau seul est valide. Le **niveau de recrutement** des élèves (BEPC, probatoire, baccalauréat) est une donnée **d'élèves** (saisie annuelle) : il n'entre pas dans ce module et n'influence pas les niveaux de l'établissement.
- **RG-51** Un niveau sans option (ex. 6ème standard) est valide dans le général.
- **RG-52** Équipements et commodités : valeurs booléennes, nombres, choix unique ou choix multiples (`commodites_profil.csv`). Les sources d'**électricité** et d'**eau** sont à choix multiples : un établissement peut en avoir plusieurs. Une réponse vide signifie « non renseigné », **pas** « non ».
- **RG-53** Les photos ne sont **pas bloquantes**. Un indicateur de complétude du profil est calculé (logo, couverture, au moins 10 photos de la galerie, GPS validé, classes ouvertes, commodités, devise) ; un rappel (notification) est envoyé à l'établissement tant qu'il manque des éléments.

## H. Import
- **RG-60** L'import est **idempotent** : relancer le même fichier met à jour ou ignore, sans doublon (clé : matricule ; à défaut nom normalisé + arrondissement).
- **RG-61** L'import ne génère jamais de nouveau matricule ; il conserve le matricule du fichier.
- **RG-62** Chaque ligne est classée : créée, mise à jour, ignorée, en erreur ; le rapport est téléchargeable.

- **RG-63** Le **modèle d'import** est fourni et généré par la plateforme (versionné, adapté au périmètre, listes à jour). L'import refuse les modèles trop anciens et les lignes hors périmètre.

## I. Référentiels et configuration
- **RG-70** Aucune liste n'est codée en dur ; toutes sont des tables administrables (`04`).
- **RG-71** Un élément de référentiel **utilisé** ne se supprime pas : il se désactive. Les `code` ne sont pas modifiables après usage.
- **RG-72** Modifier un code du matricule crée une **nouvelle version de codification** (journalisée) et affiche le nombre d'établissements déjà immatriculés avec l'ancienne valeur (qui ne changent pas).

## J. Attestation
- **RG-80** L'attestation est un **.docx** généré à partir d'un gabarit selon la direction et le secteur ; le **numéro** et la **date** restent **modifiables** par l'agent avant signature.
- **RG-81** L'attestation est signée **à la main** par le ministre sur le document imprimé ; le scan signé peut être téléversé. Tant qu'il manque, la page de vérification indique « **non encore signée** ».
- **RG-82** Le QR code de l'attestation ouvre une page **publique de vérification** (jeton aléatoire) affichant : nom de l'établissement, matricule, statut du dossier, direction, date du RN et état de l'attestation (`09` §4). Aucune donnée personnelle.

## K. Traçabilité et sécurité
- **RG-90** Toute création, modification ou suppression est journalisée (qui, quand, avant, après).
- **RG-91** Les droits sont vérifiés côté serveur pour chaque requête (`03`).
- **RG-92** Les fichiers sont stockés hors du dossier public, contrôlés par type MIME réel, taille et empreinte ; les images sont redimensionnées.

## Compléments — attestation, dossier, compte établissement
- **RG-83** Une attestation peut être **annulée** (motif obligatoire, `attestation.annuler`) ; la page de vérification affiche alors « annulée ». Il n'existe pas d'état « suspendu ».
- **RG-84** Le statut du dossier a une **source de vérité** unique (`dossier_immatriculation.statut`) ; `etablissement.statut_dossier` n'en est que le miroir en lecture seule.
- **RG-85** Le compte établissement ne modifie que les champs listés dans `03` §3 bis.
- **RG-111** La gestion de certains référentiels peut être **déléguée à une direction** par famille de niveaux (`delegation_referentiel`) : par défaut, la **DEN** gère les niveaux et les options de la famille **normal** ; la DESTP (technique) et la DESG (général) sont désactivées par défaut et activables par le super-administrateur. Sont éligibles les directeurs et les responsables habilités (`peut_gerer_referentiels`). La délégation ne couvre **jamais** les codes du matricule, les rôles, les utilisateurs ni la géographie. Toute modification est journalisée ; désactivation plutôt que suppression.

## L. Internationalisation et mobile
- **RG-93** La plateforme est **entièrement bilingue français/anglais** : interface, messages d'erreur et de validation de l'API, courriels et notifications, modèle et rapport d'import, pages publiques (vérification d'attestation), documents générés. La langue est celle de **la préférence de l'utilisateur** (à défaut, celle du navigateur, à défaut le français) ; la bascule est accessible partout, y compris sur la page de connexion et la page publique.
- **RG-94** Chaque élément de référentiel porte `libelle_fr` **et** `libelle_en`. À la création d'un élément, les deux sont demandés ; si le libellé EN manque, l'interface retombe sur le FR et l'élément est signalé « traduction manquante » dans l'administration.
- **RG-95** Les données **saisies** par les utilisateurs (noms, adresses, références d'actes, légendes) ne sont pas traduites. Les dates, nombres et libellés de formulaire suivent la langue active.
- **RG-96** L'attestation d'immatriculation est **toujours bilingue** (FR/EN), indépendamment de la langue de l'utilisateur.
- **RG-97** La conception est **mobile first** : tout écran est conçu d'abord pour un téléphone (largeur 360 px), puis adapté aux écrans plus grands. Toute fonction du module 1 est utilisable sur téléphone, y compris la saisie du dossier, la validation GPS/photos, l'import (téléchargement et envoi du fichier) et la consultation de la carte.

## M. Consultation, filtres, distances, proximité (`13`)
- **RG-100** Tout champ collecté sur l'établissement est **filtrable** via le catalogue `champ_filtrable` ; les filtres issus des référentiels (commodités, types de locaux, spécialités, niveaux, options) sont créés **automatiquement**.
- **RG-101** Plusieurs valeurs d'un même filtre se combinent en **OU**, des filtres différents en **ET** ; le mode avancé autorise des groupes ET/OU/NON. « Non renseigné » est distinct de « non ».
- **RG-102** Le serveur **n'accepte jamais** de SQL ou de fragment de requête du client : l'arbre de filtres est validé contre le catalogue. Le **périmètre** est toujours ajouté côté serveur, y compris pour la carte et les exports.
- **RG-103** Les exports (CSV, Excel) respectent le périmètre et les permissions sur les données personnelles ; ils sont **journalisés** ; au-delà de la limite synchrone, ils sont **asynchrones** (lien valable 48 h).
- **RG-103 bis** La **fiche d'un établissement** se télécharge en **PDF** par toute personne qui peut la voir, l'établissement compris pour la sienne. Elle ne contient **rien de plus que l'écran** de cette personne (données personnelles et photos non validées exclues selon les mêmes droits). Chaque téléchargement est **journalisé**. Elle ne remplace pas l'attestation.
- **RG-104** Les distances sont des distances **à vol d'oiseau** (Haversine, rayon 6 371,0088 km), calculées par le serveur ; l'interface l'indique.
- **RG-105** La recherche de proximité accepte trois centres : un établissement, un point quelconque, **la position de l'utilisateur** (non stockée). Rayon par défaut 1 km, maximal 50 km (configurables).
- **RG-106** La recherche de proximité est l'une des **deux seules exceptions** au cloisonnement (l'autre : RG-45) : hors périmètre, seuls nom, matricule, type, ordre, secteur, sous-système, statut, position et distance sont renvoyés ; requêtes **journalisées** et **limitées en débit**.
- **RG-107** Seuls les établissements à **position validée** sont détectables ; tout résultat indique le nombre d'établissements **sans position validée** dans l'**arrondissement** et dans le **département** du centre (les deux nombres sont affichés), pour ne pas laisser croire à l'absence de voisins. Pour un point libre ou « ma position », l'arrondissement retenu est celui de l'établissement localisé **le plus proche** (approximation signalée à l'écran, en attendant des limites géographiques).
- **RG-108** À la saisie d'une position dans un dossier, une **vérification de proximité** est lancée automatiquement ; elle est **informative et non bloquante** (obligation d'exécution configurable), enregistrée avec le dossier et visible du validateur.
- **RG-109** Par défaut, les établissements **fermés** et **clandestins** sont exclus des résultats de proximité (modifiable par l'utilisateur).
- **RG-110** Les **ateliers** sont réservés aux établissements d'enseignement **technique ou polyvalent** (type d'enseignement qui demande des natures techniques) : la rubrique n'est ni proposée ni acceptée pour les autres. Un atelier peut être rattaché à une **spécialité** (`etablissement_local.specialite_id`) afin de répondre à des filtres du type « atelier de couture ».

## N. Compte établissement : inscription et accès (`14`)
- **RG-120** **Pas de création automatique** des comptes : chaque établissement crée lui-même son compte via la page publique d'inscription. Un seul compte principal par établissement.
- **RG-121** Éligibilité : matricule existant, dossier `VALIDE` et statut **`OUVERT_FONCTIONNEL`** ; sinon inscription impossible (message générique).
- **RG-122** Vérification d'identité : matricule + nom de l'établissement + nom du **chef d'établissement en poste** + référence de l'**arrêté d'ouverture**, puis **code de vérification** envoyé au contact enregistré au dossier. Les établissements publics et privés suivent le même parcours (le fondateur n'intervient pas).
- **RG-123** Si aucun chef ou aucun contact n'est enregistré (ou inaccessible), l'établissement passe par une **demande manuelle** traitée par un agent du périmètre.
- **RG-124** **Anti-énumération** : message unique et générique en cas d'échec ; aucune donnée du dossier révélée avant la réussite de l'identification ; limitation de débit par IP et par matricule ; protection anti-robot.
- **RG-125** **Accès conditionné au statut** : création de compte, connexion, session, réinitialisation du mot de passe et modifications ne sont possibles que si l'établissement est « ouvert et fonctionnel », **vérifié à chaque requête**. Un changement de statut vers non fonctionnel, fermé ou clandestin **coupe immédiatement les sessions** ; le compte est conservé.
- **RG-126** Au retour du statut « ouvert et fonctionnel », l'accès est rétabli automatiquement (paramètre `compte_etablissement.reactivation_auto`).
- **RG-127** La réinitialisation du mot de passe suit les mêmes conditions ; la réponse est **identique** que le compte existe, soit éligible ou non ; aucun email n'est envoyé si le compte est inéligible.
- **RG-128** Un agent du périmètre peut suspendre ou réinitialiser le compte ; un changement de chef notifie les agents (« ré-vérification conseillée »).
- **RG-129** Toutes les tentatives, demandes et décisions sont journalisées.

## O. Notifications (US-024)
- **RG-130** Toute notification passe par **un service unique** : elle est destinée à un ou plusieurs utilisateurs (résolus par rôle et périmètre au moment de l'envoi), **affichée dans l'application** (centre de notifications, non-lus) et **envoyée par courriel** si le destinataire a une adresse.
- **RG-131** Le texte est une **clé de traduction avec paramètres**, rendue dans la **langue du destinataire** à l'affichage et à l'envoi (FR/EN).
- **RG-132** L'envoi de courriels est **asynchrone**, avec reprises en cas d'échec ; un échec d'envoi ne bloque jamais l'action métier. Aucun courriel ne contient de donnée personnelle sensible (le message renvoie vers l'application).
- **RG-133** Les notifications destinées au **compte établissement** respectent la condition d'accès liée au statut (`14`) : aucune notification n'est affichée à un compte dont l'accès est coupé.
