# 03 — Rôles, permissions et périmètres

## 1. Principe : séparer « ce que je peux faire » et « sur quoi »
- Un **rôle** = un ensemble de permissions (actions).
- Un **périmètre** = le sous-ensemble d'établissements concerné.
- Un utilisateur a **un rôle** et **un ou plusieurs périmètres**. On ne crée pas un rôle par combinaison (« DESG public », « DEN ENIET »…).

### Périmètre
Une ligne de périmètre = `(direction, secteur, branche)` :
- `direction` : DESG, DESTP ou DEN (obligatoire, sauf périmètre « global lecture »).
- `secteur` : `PUBLIC`, `PRIVE` ou `NULL` (= les deux).
- `branche` : `NORMAL_GENERAL`, `NORMAL_TECHNIQUE` ou `NULL` (= toutes) ; ne s'applique qu'à la DEN.
- Indicateur `global_lecture` : voit tout, en **lecture seule**.

Exemples :
| Utilisateur | Rôle | Périmètre |
|---|---|---|
| Directeur de la DESG | DIRECTEUR | (DESG, NULL, NULL) |
| Sous-directeur des établissements privés de la DESG | RESPONSABLE | (DESG, PRIVE, NULL) |
| Chef de service ENIET public | RESPONSABLE | (DEN, PUBLIC, NORMAL_TECHNIQUE) |
| Cadre DESTP privé | AGENT | (DESTP, PRIVE, NULL) |
| Agent d'appui de la DEN (général et technique) | AGENT | (DEN, NULL, NULL) |
| Cabinet / inspection | CONSULTATION | global_lecture |

## 2. Rôles
| Rôle | Description |
|---|---|
| `SUPER_ADMIN` | Référentiels, codes du matricule, utilisateurs de tout niveau, import, corrections exceptionnelles tracées. Accès global. Le **premier compte** est créé par une **commande console** (US-007). |
| `DIRECTEUR` | Tout dans sa direction (public et privé) ; peut **déléguer** en créant des utilisateurs au périmètre réduit. |
| `RESPONSABLE` | Chef de service / sous-directeur : voir, modifier, **valider** l'immatriculation, valider GPS et médias, gérer les actes dans son périmètre ; peut créer des utilisateurs de rang inférieur si la permission de délégation lui est accordée. |
| `AGENT` | Cadre : crée et modifie les dossiers, soumet à validation ; **valide la position GPS et les photos** après consultation ou descente. Ne valide pas l'immatriculation. |
| `CONSULTATION` | Lecture seule (périmètre global ou restreint). Ne crée ni ne modifie. |
| `ETABLISSEMENT` | Compte lié à **un seul** établissement : renseigne son profil (classes, équipements, photos, proposition GPS, contacts). |

## 3. Matrice des permissions (fixe, déclarée en configuration)
| Permission | SUPER_ADMIN | DIRECTEUR | RESPONSABLE | AGENT | CONSULTATION | ETABLISSEMENT |
|---|:-:|:-:|:-:|:-:|:-:|:-:|
| `etablissement.voir`, et télécharger la fiche en PDF (RG-103 bis) | ✔ | ✔ | ✔ | ✔ | ✔ | son établissement |
| `etablissement.creer` / `modifier` | ✔ | ✔ | ✔ | ✔ | ✘ | profil seulement |
| `etablissement.supprimer` (fiche créée par erreur, sans matricule) | ✔ | ✔ | ✔ | ✘ | ✘ | ✘ |
| `immatriculation.soumettre` | ✔ | ✔ | ✔ | ✔ | ✘ | ✘ |
| `immatriculation.valider` (génère matricule) | ✔ | ✔ | ✔ | ✘ | ✘ | ✘ |
| `acte.saisir` (créer/modifier un acte et ses pièces) | ✔ | ✔ | ✔ | ✔ | ✘ | ✘ |
| `acte.appliquer` (déclencher les effets d'une extension) | ✔ | ✔ | ✔ | ✘ | ✘ | ✘ |
| `gps.proposer` | ✔ | ✔ | ✔ | ✔ | ✘ | ✔ |
| `gps.valider` | ✔ | ✔ | ✔ | ✔ | ✘ | ✘ |
| `media.televerser` | ✔ | ✔ | ✔ | ✔ | ✘ | ✔ |
| `media.valider` | ✔ | ✔ | ✔ | ✔ | ✘ | ✘ |
| `extension_technique.initier` (exception B ci-dessous) | ✔ | ✔ (DESTP) | ✔ (DESTP) | ✔ (DESTP, saisie) | ✘ | ✘ |
| `referentiel.gerer_famille` (référentiels d'une famille déléguée à sa direction, `04`) | ✔ | ✔ (si délégué) | ✔ (si délégué et habilité) | ✘ | ✘ | ✘ |
| `compte_etablissement.gerer` (suspendre, réinitialiser, traiter les demandes manuelles) | ✔ | ✔ | ✔ | ✔ | ✘ | ✘ |
| `attestation.generer` / `suivre` (ajuster numéro et date, téléverser le scan signé) | ✔ | ✔ | ✔ | ✔ | ✘ | ✘ |
| `attestation.annuler` | ✔ | ✔ | ✘ | ✘ | ✘ | ✘ |
| `utilisateur.deleguer` | ✔ | ✔ | selon config | ✘ | ✘ | ✘ |
| `etablissement.exporter` | ✔ | ✔ | ✔ | ✔ | ✔ | ✘ |
| `donnees_personnelles.voir` / exporter (fondateur, chef, contacts) | ✔ | ✔ | ✔ | ✔ | selon config | ✘ |
| `filtre.enregistrer` (privé) / `filtre.partager` | ✔ | ✔ / ✔ | ✔ / ✔ | ✔ / ✘ | ✔ / ✘ | ✘ |
| `proximite.verifier` (exception de cloisonnement, `13` §7.4) | ✔ | ✔ | ✔ | ✔ | ✔ | ✘ |
| `import.lancer` (et téléchargement du modèle) | ✔ | ✔ (périmètre) | ✔ (périmètre) | ✘ | ✘ | ✘ |
| `referentiel.gerer`, `codification.gerer` | ✔ | ✘ | ✘ | ✘ | ✘ | ✘ |
| `matricule.correction_exceptionnelle` | ✔ | ✘ | ✘ | ✘ | ✘ | ✘ |
| `audit.voir` | ✔ | ✔ (sa direction) | ✘ | ✘ | ✘ | ✘ |

Le **cadre** (AGENT) génère l'attestation et en ajuste le numéro et la date avant signature ; il ne valide pas l'immatriculation.

**Après la validation**, `etablissement.modifier` et `acte.saisir` ne suffisent plus pour changer l'identité, la localisation, le profil d'immatriculation, le fondateur et les arrêtés de création et d'ouverture : il faut aussi `immatriculation.valider` (`07` §5).

Toutes les permissions s'évaluent **dans le périmètre** de l'utilisateur. L'initialisation de la séquence du matricule lors d'un import reste réservée au `SUPER_ADMIN`. La permission d'import des directeurs et responsables est configurable (retirable).

## 3 bis. Ce que peut modifier le compte établissement
Liste **limitative** (tout le reste est en lecture seule ou réservé aux agents) :
| Modifiable par l'établissement | Réservé aux agents/responsables |
|---|---|
| téléphone, email, site web, adresse, **devise** | nom, ordre, type, branche, natures techniques |
| proposition de **position GPS** (à valider) | arrondissement, zone, ville, chefferie |
| **classes ouvertes** (niveaux, options, spécialités autorisées) | sous-système, cycles, mode, régime |
| **commodités** et **locaux** (présence, nombre, atelier par spécialité) | statut de l'établissement, actes, matricule, RN |
| **logo et photos** (validation par un agent) | fondateur |
| **chef d'établissement** : ajout d'un nouveau chef avec date de prise de fonction (journalisé) `[À CONFIRMER]` | titre de propriété, superficie |
Les modifications du compte établissement sont toutes journalisées ; celles qui concernent la position GPS et les médias passent par la validation d'un agent.

## 4. Règles de visibilité (Voters)
Soit un établissement `E` avec `direction_courante`, `direction_creation` (origine, jamais modifiée), `ordre.secteur`, `branche`.

- **Lecture** autorisée si une ligne de périmètre correspond à `E` via la direction courante **ou** la direction de création (traçabilité après transfert), ou si `global_lecture`.
- **Écriture** autorisée uniquement si une ligne de périmètre correspond via la **direction courante** (et le secteur, et la branche si renseignée).
- Correspondance : `direction` égale ; `secteur` NULL ou égal à `E.ordre.secteur` ; `branche` NULL ou égale à `E.branche`.
- Après le passage au **polyvalent** (extension technique), la direction courante devient DESTP ; la DESG conserve la **lecture** (via `direction_creation`) mais ne peut plus modifier.
- Les listes, recherches, exports, statistiques et pièces jointes appliquent le même filtre (requête filtrée, pas seulement masquage d'interface).

Passage au polyvalent : voir l'**exception B** ci-dessous (initié par la DESTP).

### Exceptions limitées au cloisonnement (deux, et seulement deux)

**Exception A — Vérification de proximité**
La fonction de proximité (`13` §7) interroge les établissements hors périmètre. Pour ceux-ci, elle renvoie uniquement : nom, matricule, type, ordre, secteur, sous-système, statut, position, distance. Elle est journalisée et limitée en débit, et n'ouvre aucun accès à la fiche.

**Exception B — Extension technique d'un établissement général (passage au polyvalent).** La **DESTP** initie le passage d'un établissement général au polyvalent (RG-45). Comme elle ne voit pas les établissements de la DESG, elle dispose de la permission `extension_technique.initier`, strictement limitée à :
1. une **recherche ciblée** (matricule exact, ou nom + arrondissement) qui ne renvoie que : nom, matricule, type, ordre, secteur, sous-système, arrondissement, statut, et seulement pour les établissements de **type général**, de **direction courante DESG**, dont le **secteur** correspond au périmètre de l'utilisateur DESTP ; journalisée et limitée en débit ;
2. la **saisie d'un acte d'extension** `AJOUT_ENSEIGNEMENT_TECHNIQUE` (référence, date, pièce, **natures techniques**) sur cet établissement ;
3. son **application** (`acte.appliquer`, réservée aux responsables et directeurs DESTP), qui transfère l'établissement à la DESTP.

Cette exception ne donne **aucun autre droit**. Avant l'application, l'établissement reste intégralement sous la DESG, qui voit l'acte en attente et est notifiée (information, sans veto `[À CONFIRMER]`). Après, la DESTP en devient l'unique éditrice ; la DESG garde la lecture (direction de création).

## 5. Création d'un établissement : valeurs déduites
- L'utilisateur DESG → type `GENERAL`. DEN → type `NORMAL` (branche obligatoire, imposée si le périmètre l'impose). DESTP → choix entre `TECHNIQUE` et `POLYVALENT`.
- Si le périmètre de l'utilisateur est limité à un secteur, seuls les **ordres** de ce secteur sont proposés.
- Si l'utilisateur a plusieurs directions, il choisit la direction ; les choix suivants en découlent.

## 6. Délégation
Un utilisateur qui crée un compte ne peut accorder :
- qu'un **rôle inférieur ou égal** au sien (jamais SUPER_ADMIN) ;
- qu'un **périmètre inclus** dans le sien (direction, secteur, branche) ;
- que des permissions qu'il détient lui-même.
Il peut suspendre ou réinitialiser les comptes qu'il a créés (et ceux de son périmètre s'il est DIRECTEUR). Toute opération est journalisée.

### Mot de passe provisoire (US-026)
Quand le courriel d'invitation n'arrive pas, un mot de passe provisoire peut être donné de vive voix : propre à chaque compte, tiré au hasard, affiché une seule fois, valable 72 h (configurable), à changer dès la première connexion.
| Compte | Qui le donne |
|---|---|
| Compte interne **jamais connecté** | qui peut créer ce compte (rôle et périmètre) |
| Compte interne **déjà utilisé** | `SUPER_ADMIN` seulement |
| Compte établissement | `compte_etablissement.gerer`, dans son périmètre |
| `SUPER_ADMIN` | personne à l'écran : commande console |

## 7. Compte établissement
**Pas de création automatique** : chaque établissement crée **lui-même** son compte depuis la page publique d'inscription, après **vérification de son identité** (matricule, nom, chef d'établissement en poste, référence de l'arrêté d'ouverture, code envoyé au contact enregistré) ; à défaut, par **demande manuelle** validée par un agent. Détail : `14`.
- **Un seul compte principal** par établissement, lié à cet établissement ; il ne voit jamais d'autre établissement.
- **Condition d'accès permanente** : création, connexion, session et réinitialisation du mot de passe ne sont possibles **que si l'établissement est « ouvert et fonctionnel »** (non fonctionnel, fermé, clandestin : accès refusé). Contrôle à **chaque requête** ; le compte est conservé et l'accès revient automatiquement au retour du statut (configurable).
- Les agents du périmètre peuvent suspendre le compte, le réinitialiser (ré-inscription) et traiter les demandes manuelles (`compte_etablissement.gerer`).

## 8. Authentification et sécurité des comptes
Mot de passe fort, verrouillage progressif après échecs, session expirante, réinitialisation par lien à usage unique, journalisation des connexions. Double authentification (TOTP) : prévue, non bloquante pour le module 1.
