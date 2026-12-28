# 14 — Compte établissement : inscription, vérification d'identité et conditions d'accès

## 1. Principes
- Il n'est **pas possible** de créer les comptes un par un : chaque établissement **crée lui-même son compte** depuis une page publique (bilingue, mobile first).
- Le compte doit être **rattaché au bon établissement** et créé par une personne **qui le représente réellement** : l'identité est vérifiée avant toute création.
- Le **chef d'établissement** (appelé aussi *principal*, *proviseur*… selon l'établissement) existe aussi bien dans les établissements **publics** que **privés** : c'est le facteur d'identité commun. Les établissements publics n'ont pas de fondateur.
- L'accès est **conditionné au statut** : un établissement qui n'est pas « **ouvert et fonctionnel** » ne peut ni créer de compte, ni se connecter, ni réinitialiser son mot de passe.
- Un seul **compte principal** par établissement.

## 2. Éligibilité
Un établissement peut avoir un compte si, **au moment de la demande** :
1. il possède un **matricule** et son dossier est `VALIDE` (immatriculé ou importé) ;
2. son statut est **`OUVERT_FONCTIONNEL`** ;
3. il n'a pas déjà de compte actif (sinon : « mot de passe oublié »).
Les établissements `NON_FONCTIONNEL`, `FERME` ou `CLANDESTIN` sont **inéligibles**, de même que ceux sans matricule.

## 3. Parcours d'inscription (page publique « Créer le compte de mon établissement »)
**Étape 1 — Identification de l'établissement.** Champs :
| Champ | Contrôle |
|---|---|
| Matricule* | exact (casse et espaces ignorés) |
| Nom de l'établissement* | rapprochement normalisé (accents, casse, ponctuation, mots usuels) avec tolérance d'une faute de frappe |
| Nom du **chef d'établissement** (principal/proviseur) en poste* | comparé au chef **en cours** du dossier (prénoms/noms dans n'importe quel ordre, tolérance d'une faute de frappe) |
| Référence de l'**arrêté d'ouverture*** | normalisée (espaces, barres, casse) et comparée à l'acte d'ouverture du dossier |
Les quatre doivent correspondre. Une protection anti-robot est appliquée. **En cas d'échec**, un message **unique et générique** est affiché (« Les informations ne correspondent pas à un établissement éligible. Vérifiez-les ou contactez votre direction. ») sans préciser quel champ est faux ni pourquoi (statut, matricule inexistant, etc.).

**Étape 2 — Code de vérification.** Un code à **6 chiffres** est envoyé au **contact enregistré au dossier** (email de l'établissement ou du chef ; SMS si une passerelle est disponible). Le contact n'est montré que **masqué** (ex. `m***@gmail.com`) et **seulement après** réussite de l'étape 1. Validité 15 minutes, 5 essais, renvois limités. Si **aucun contact** n'est enregistré, ou si la personne n'y a pas accès, elle passe par la **demande manuelle** (§4).

**Étape 3 — Création du compte.** La personne saisit son nom, son **email** (vérifié par un lien), son **téléphone**, un mot de passe conforme à la politique, sa langue, et accepte les conditions d'utilisation. Cet email peut être différent de celui du dossier.

**Étape 4 — Confirmation.** Le compte devient actif après la vérification de l'email. L'identité est marquée `AUTO` (date, heure). Journalisation complète.

## 4. Demande manuelle (repli)
Cas : aucun chef enregistré, aucun contact enregistré, changement de chef non encore enregistré, code inaccessible.
1. La personne renseigne les mêmes informations (sans erreur bloquante sur le chef ou le contact), ses coordonnées et joint un **justificatif** (décision ou lettre de nomination, pièce d'identité, courrier de l'établissement, selon la configuration).
2. Un **agent du périmètre de l'établissement** (`compte_etablissement.gerer`) voit la demande dans une file, vérifie auprès de l'établissement (appel, dossier), puis **approuve** ou **rejette** (motif obligatoire).
3. L'approbation envoie à l'email du demandeur un **lien d'activation à usage unique** (valable 72 h) ; l'identité est marquée `MANUEL`. Le rejet est notifié. Une demande expire après 30 jours.
4. Les conditions d'éligibilité (§2) sont **revérifiées** à l'approbation et à l'activation.
5. Si le courriel n'arrive pas, l'agent peut donner un **mot de passe provisoire** à la place du lien (US-026, `03` §6), depuis la page du compte, une fois la demande approuvée : 72 h, à changer dès la première connexion. L'adresse reste alors « non vérifiée » : aucune réinitialisation par courriel n'est possible tant qu'elle l'est.

## 5. Accès conditionné au statut (règle centrale)
| Action | Ouvert et fonctionnel | Non fonctionnel | Fermé | Clandestin |
|---|:-:|:-:|:-:|:-:|
| Créer le compte (inscription ou demande) | ✔ | ✘ | ✘ | ✘ |
| Se connecter | ✔ | ✘ | ✘ | ✘ |
| Session en cours | ✔ | **coupée** | **coupée** | **coupée** |
| Réinitialiser le mot de passe | ✔ | ✘ | ✘ | ✘ |
| Modifier le profil | ✔ | ✘ | ✘ | ✘ |
- Le statut est vérifié **à chaque requête** du compte établissement (pas seulement à la connexion).
- Dès qu'un agent (ou un import) change le statut vers un état non fonctionnel, les **sessions sont révoquées** immédiatement.
- Le compte et ses données sont **conservés** (pas supprimés). Au retour du statut « ouvert et fonctionnel », l'accès est **rétabli automatiquement** (`compte_etablissement.reactivation_auto`, défaut oui), sans nouvelle inscription.
- **Messages** (sans fuite d'information) : identifiants incorrects = message habituel ; identifiants corrects mais statut bloquant = « L'accès à cet espace n'est pas disponible pour le statut actuel de votre établissement. Veuillez contacter la direction concernée. » ; réinitialisation du mot de passe = réponse **neutre** identique, que le compte existe, soit éligible ou non (« Si les informations correspondent à un compte autorisé, un lien a été envoyé »), et **aucun email n'est envoyé** si le compte est inéligible.
- Les agents de la direction continuent d'accéder normalement à la fiche, quel que soit le statut.

## 6. Réinitialisation du mot de passe
Lien à usage unique valable 1 heure, envoyé à l'**email du compte** uniquement si l'établissement est éligible (§2/§5) et l'email vérifié ; limitation de débit ; à la réussite, toutes les autres sessions sont révoquées.

## 7. Gestion par les agents
Avec `compte_etablissement.gerer` (périmètre de l'établissement) : consulter l'état du compte ; **suspendre** manuellement (motif) ; **réinitialiser le compte** (supprime les identifiants et oblige à se réinscrire, utile après un changement de chef) ; traiter les demandes manuelles. Quand un **nouveau chef** est enregistré (ou que le nom ou la date du plus récent change, à l'écran ou par un import) alors qu'un compte existe, les agents du périmètre reçoivent une notification « ré-vérification conseillée » (aucun blocage automatique). Tout est journalisé.

## 8. Sécurité
- **Anti-énumération** : messages génériques, temps de réponse comparables, aucune indication sur l'existence d'un matricule ou d'un statut.
- **Limitation de débit** par adresse IP et par matricule (défaut : 5 échecs par heure et par matricule, puis blocage d'une heure) ; protection anti-robot ; alerte aux agents du périmètre après des échecs répétés sur un même matricule.
- Codes de vérification **hachés**, à usage unique, expirants ; jetons d'activation hachés ; aucun mot de passe n'est jamais envoyé par courriel (un mot de passe provisoire se donne de vive voix, §4).
- Aucune donnée du dossier n'est révélée avant la réussite de l'étape 1 (contacts masqués seulement ensuite).
- Un email ne peut être lié qu'à **un seul** compte établissement.
- Toutes les tentatives (matricule saisi, IP, résultat interne) sont journalisées.

## 9. Paramètres de configuration (tous modifiables)
`inscription.exiger_reference_ouverture` (oui), `inscription.exiger_code_verification` (oui), `inscription.code_validite_minutes` (15), `inscription.code_essais_max` (5), `inscription.echecs_max_par_matricule_heure` (5), `inscription.defi_bits` (14) et `inscription.defi_secondes` (3) (calcul demandé au navigateur et délai minimal, contre les robots), `inscription.demande_manuelle_active` (oui), `inscription.lien_activation_heures` (72), `inscription.demande_expiration_jours` (30), `inscription.demandes_max_par_ip_heure` (20), `inscription.demandes_max_par_matricule_jour` (5, `[À CONFIRMER]`), `inscription.journal_annees` (5) et `inscription.codes_jours` (30) (conservation, `[À CONFIRMER]`), `compte_etablissement.reactivation_auto` (oui), `inscription.envois_max_par_heure` (6 : codes et liens d'un même établissement), `inscription.conditions_version`, `inscription.mots_usuels` et `inscription.civilites` (mots ignorés dans les comparaisons). Dans `config/services.yaml`, ils commencent par `app.`.

## 10. Données
Tables `demande_compte_etablissement`, `code_verification_inscription`, `tentative_inscription` et champs de `utilisateur` : voir `04` §3.

## 11. Tests d'acceptation
- Inscription réussie d'un établissement **public** (sans fondateur) et d'un **privé**.
- Chaque champ erroné (matricule, nom, chef, référence d'ouverture) donne le **même** message générique.
- Établissement `NON_FONCTIONNEL`, `FERME`, `CLANDESTIN` ou sans matricule : inscription **refusée** avec le message générique.
- Établissement sans chef enregistré ou sans contact : orienté vers la **demande manuelle**.
- 6 tentatives erronées sur un matricule : blocage temporaire et alerte.
- Compte existant dont l'établissement devient `FERME` : requête suivante **refusée**, session coupée, réinitialisation **sans email** ; retour à « ouvert et fonctionnel » : accès rétabli.
- Réinitialisation du mot de passe : réponse identique pour compte existant, inexistant et inéligible.
- Demande manuelle approuvée puis activée ; rejetée ; expirée.
- Un agent d'une autre direction ne voit pas les demandes d'un établissement hors de son périmètre.
- Parcours complet sur téléphone, en français et en anglais.
