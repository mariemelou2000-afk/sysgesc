# 01 — Vision et périmètre

## 1. Contexte
Le Ministère des Enseignements Secondaires (MINESEC) gère aujourd'hui l'immatriculation des établissements de façon manuelle. Trois directions en ont la charge :

| Direction | Établissements gérés |
|---|---|
| **DESG** — Direction de l'enseignement secondaire général | enseignement général |
| **DESTP** — Direction de l'enseignement secondaire technique et professionnel | enseignement technique **et polyvalent** (général + technique) |
| **DEN** — Direction de l'enseignement normal | enseignement normal : ENIEG (normal général) et ENIET (normal technique) |

Dans chaque direction, une **sous-direction gère les établissements publics** et une autre **les établissements privés**. À la DEN, les ENIEG et les ENIET sont suivis séparément.

## 2. Objectif du produit
Une plateforme unique pour enregistrer et suivre les établissements secondaires : immatriculation, suivi administratif, puis échanges de documents, notifications, subventions, cartographie, saisie annuelle. Elle sera développée par modules.

## 3. Périmètre du module 1 (ce cahier des charges)
Inclus :
1. Gestion des **utilisateurs, rôles et périmètres** (direction → secteur public/privé → branche).
2. **Fiche de l'établissement** : identité, actes, localisation (avec géolocalisation GPS validée), contacts, statut, fondateur, chef d'établissement.
3. **Profil** de l'établissement : sous-système, type, cycles, régime, mode, classes ouvertes (niveaux et séries/spécialités), équipements et commodités, logo et photos.
4. **Actes administratifs** : création, ouverture, extension (historisés).
5. **Immatriculation** : saisie, validation, génération du matricule (immuable), génération de l'attestation (Word, signée à la main par le ministre).
6. **Import** des établissements existants avec conservation de leur matricule.
7. **Compte établissement** en **libre-service** : l'établissement crée lui-même son compte après **vérification de son identité** (matricule, nom, chef d'établissement en poste, référence de l'arrêté d'ouverture, code de vérification), uniquement s'il est « ouvert et fonctionnel » (`14`) ; il renseigne ensuite son profil (classes ouvertes, équipements, photos, proposition de position GPS).
8. **Administration des référentiels** (toutes les listes de choix sont des tables).
9. **Page publique de vérification** d'une attestation (QR code), sans données personnelles.
10. **Consultation du répertoire** : liste avec **tous les filtres possibles** (catalogue extensible), exports CSV/Excel, **carte** des établissements, **outils de distance**, **recherche de proximité** (autour d'un établissement, d'un point ou de « ma position ») et **alerte de voisinage** à l'immatriculation (`13`).

Exclus (modules futurs, à ne pas implémenter mais à ne pas empêcher) : saisie annuelle (élèves, enseignants, résultats, infrastructures détaillées, finances), échange de documents, notifications avancées, subventions, tableaux de bord statistiques, carte **publique** (la carte interne authentifiée est incluse au module 1).

## 4. Utilisateurs
Agents (cadres) des directions, chefs de service, sous-directeurs, directeurs, comptes de consultation globale, super-administrateur, comptes d'établissement. Détail : `03-roles-permissions.md`.

## 5. Contraintes principales
- Le matricule doit respecter le format historique (`06-matricule.md`) et ne **jamais changer**.
- Les matricules existants sont **conservés tels quels** (aucune ré-immatriculation).
- Cloisonnement strict des données entre directions, puis entre secteurs.
- Aucune liste de choix en dur : tout est administrable.
- Plateforme **entièrement bilingue français/anglais** (interface, messages, courriels, documents, import) et **mobile first** : toute fonction est utilisable sur téléphone (descentes de terrain : GPS et photos), y compris avec une connexion limitée.

## 6. Critères de réussite du module 1
- Un agent peut enregistrer un établissement, un validateur peut le valider, et le système produit un matricule correct et une attestation Word prête à signer.
- Les établissements existants sont importés sans modifier leur matricule.
- Aucun utilisateur ne voit ni ne modifie un établissement hors de son périmètre.
- Les administrateurs corrigent les référentiels sans intervention d'un développeur.
- Un utilisateur télécharge le **modèle d'import** depuis la plateforme, le renseigne et importe ses établissements sans aide extérieure.
- Tout le parcours d'immatriculation se fait **sur téléphone** et dans **les deux langues**.
- Un agent peut filtrer le répertoire sur n'importe quelle donnée collectée, l'exporter, le voir sur carte, et savoir en quelques secondes s'il existe un établissement à moins de 1 km d'une position donnée.
