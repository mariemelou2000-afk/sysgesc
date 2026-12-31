# 13 — Consultation, filtres, carte, distances et proximité

Ce document décrit les écrans de **consultation** du répertoire. Ils s'appuient sur les données du module 1 et doivent rester **extensibles** : les données de la saisie annuelle (effectifs, enseignants, résultats…) s'ajouteront plus tard au catalogue des filtres sans refonte.

## 1. Vue d'ensemble
Une page **« Établissements »** à deux vues partageant les **mêmes filtres** : **Liste** et **Carte**. S'y ajoutent des **outils de distance**, une **recherche de proximité** et des **exports**. Mobile first (RG-97) : sur téléphone, les filtres sont dans un tiroir plein écran, la liste en cartes, la carte en plein écran avec un panneau inférieur.

Tout résultat est limité au **périmètre** de l'utilisateur (`03`), sauf l'exception de la vérification de proximité (§7.4).

## 2. Liste
- Recherche rapide (nom, matricule, ville) ; tri par n'importe quelle colonne ; pagination côté serveur (25/50/100).
- Compteur de résultats en temps réel ; chips des filtres actifs, supprimables un à un ; bouton « Tout effacer ».
- **Colonnes choisies par l'utilisateur** (mémorisées) : nom, matricule, ordre, type, sous-système, cycles, mode, régime, statut, localisation, année d'ouverture, chef en poste, complétude, etc.
- **URL partageable** : l'état des filtres est encodé dans l'adresse (utilisable entre utilisateurs de même périmètre).
- **Filtres enregistrés** : nommer, retrouver, supprimer ; privés ou **partagés** avec son périmètre/sa direction.
- Sélection multiple de lignes → « voir sur la carte », « mesurer les distances entre ces établissements », « exporter la sélection ».

## 3. Catalogue des filtres (« tous les filtres possibles »)
Principe : **tout champ collecté sur l'établissement est filtrable.** Les filtres sont déclarés dans un **catalogue** (table `champ_filtrable`, voir `04`) et, pour une grande partie, **générés automatiquement à partir des référentiels** : ajouter une commodité, un type de local, une spécialité, un niveau ou une option crée son filtre **sans développement**.

### 3.1 Groupes de filtres
| Groupe | Filtres (liste non limitative) |
|---|---|
| **Identité** | nom (contient / commence par) ; devise ; ordre ; **secteur** public/privé ; type d'enseignement ; branche (normal) ; sous-système ; cycles ; mode de fonctionnement ; régime ; natures techniques (au moins une de / toutes) ; direction courante ; direction de création ; transféré (oui/non) |
| **Matricule** | matricule (contient / préfixe) ; composantes décodées (région, arrondissement, ordre, type, sous-système, mode, cycles) ; **année d'ouverture** (plage) ; numéro d'ordre (plage) ; matricule **importé** ; matricule **non conforme** ; numéro RN |
| **Actes et dates** | date de création, d'ouverture, d'extension (plages) ; **possède une extension** ; type d'extension ; référence d'acte (contient) ; ancienneté (années) |
| **Statut** | statut (ouvert et fonctionnel, non fonctionnel, fermé, clandestin) ; raison de non-fonctionnement ; date du statut ; **statut du dossier** ; immatriculé ou non |
| **Localisation** | région ; département ; arrondissement (multi-choix) ; zone urbaine/rurale ; ville ; chefferie ; **position GPS** : aucune / en attente / validée ; **zone dessinée** sur la carte (cercle, rectangle) ; **proximité** (§7) |
| **Fondateur et chef** | type de personne (physique/morale) ; sexe du fondateur ; profession ; nom du fondateur / du chef (contient) ; **établissement sans chef en poste** ; date de prise de fonction (plage) |
| **Classes ouvertes** | niveau (un ou plusieurs) ; option/série (A4 All, C, D, TI, Bilingue, Arts, Sciences…) ; **spécialité** (au moins une de / toutes) ; famille/nature de la spécialité ; offre le premier cycle / le second cycle ; nombre de classes ouvertes (plage) |
| **Locaux et équipements** | **pour chaque type de local** (infirmerie, bibliothèque, cantine, salle informatique, labo scientifique, labo de langues, atelier, gymnase, internat, toilettes, logement de fonction…) : présent / absent / non renseigné, **nombre minimum/maximum** ; **atelier par spécialité** (ex. atelier de couture) ; **pour chaque commodité** (électricité et sa source, eau potable et sa source, aire de jeu, espace vert, clôture, Internet, boîte à pharmacie, cantine fonctionnelle et sa gestion, accessibilité handicap) : oui / non / non renseigné, ou choix (au moins un de, tous, aucun quand plusieurs réponses sont possibles) ; places d'internat filles/garçons (plages) |
| **Foncier et site** | titre foncier présent (calculé à partir de `titre_propriete`) ; statut foncier ; site provisoire ; superficie (plage, colonne `superficie_m2`) ; superficie disponible (plage) ; distance à l'établissement public le plus proche ; nature des voies d'accès |
| **Médias et complétude** | logo présent ; couverture présente ; nombre de photos (plage) ; photos à valider ; position GPS à valider ; **complétude du profil** (plage %) ; champs manquants (lesquels) |
| **Traçabilité** | créé par ; créé / modifié entre deux dates ; dernier contact ; marqués « à compléter » ; doublons suspectés |
| **À venir** (saisie annuelle) | effectifs (par niveau, sexe), enseignants, résultats aux examens, infrastructures détaillées, financements… : ces champs s'inscrivent dans le même catalogue au moment du module |

> Exemple « atelier de couture » : filtrer sur la spécialité **couture** (`COME` couture sur mesure, `BP CF` couture flou, `IH` industrie d'habillement…) **ou** sur « atelier présent » rattaché à l'une de ces spécialités (§3.4).

### 3.2 Opérateurs selon le type de champ
Texte : contient, commence par, est exactement, vide / non vide. Liste : est l'un de, n'est aucun de. Multi-valeurs : au moins un de, tous, aucun. Booléen/commodité : oui, non, **non renseigné**. Nombre : =, ≠, ≥, ≤, entre. Date : avant, après, entre, dans les N derniers jours/mois. Géographique : dans un rayon, dans une zone dessinée.

### 3.3 Logique de combinaison
- Plusieurs valeurs d'un même filtre : **OU**. Filtres différents : **ET**.
- **Mode avancé** : groupes **ET / OU / NON** imbriqués (ex. « (infirmerie ET bibliothèque) OU cantine fonctionnelle », « SAUF statut fermé »). Sur mobile, le mode avancé est replié par défaut.
- « Non renseigné » est un état distinct de « non » (RG-52) : le filtre permet de les séparer.

### 3.4 Précision d'atelier par spécialité
`etablissement_local` d'un type **atelier** peut être rattaché à une **spécialité** (colonne facultative `specialite_id`, voir `04`) pour répondre à « atelier de couture », « atelier de menuiserie », etc. L'agent ou l'établissement indique, pour chaque atelier, la spécialité servie et le nombre.

### 3.5 Registre technique des filtres
- Table `champ_filtrable` : `code`, `libelle_fr/en`, `groupe`, `type` (TEXTE, LISTE, MULTI, BOOLEEN, NOMBRE, DATE, GEO), `source` (colonne, référentiel, commodité, type de local, spécialité…), `operateurs`, `permission_requise` (ex. filtres sur données personnelles), `actif`.
- Les entrées issues des référentiels sont **synchronisées automatiquement** quand le référentiel change.
- L'API de recherche reçoit un **arbre de filtres JSON** validé contre le catalogue (`POST /api/etablissements/recherche`) et le traduit en requêtes paramétrées. **Jamais de SQL ou de fragment fourni par le client.** Le périmètre (`03`) est **toujours** ajouté côté serveur.
- Le catalogue est exposé par `GET /api/filtres/catalogue` (libellés dans la langue de l'utilisateur) pour construire l'écran dynamiquement.

## 4. Exports
- **CSV** (UTF-8 avec BOM pour Excel, séparateur `;` ou `,` selon la langue) et **Excel (.xlsx)**.
- Export de **tout le résultat filtré** ou de la **sélection**, avec **choix des colonnes**.
- En-têtes dans la **langue de l'utilisateur** ; une feuille « Critères » (xlsx) rappelle les filtres, la date, l'utilisateur.
- Limite synchrone (5 000 lignes par défaut, configurable) ; au-delà, **export asynchrone** : notification et lien de téléchargement valable 48 h.
- Respect strict du périmètre ; les colonnes de **données personnelles** (fondateur, chef, contacts) ne sont exportables que par les rôles autorisés (`etablissement.exporter` + accès à ces données).
- Chaque export est **journalisé** (utilisateur, filtres, nombre de lignes, colonnes).
- Disponible sur téléphone (téléchargement du fichier).

## 5. Carte
- Leaflet + OpenStreetMap ; fond alternatif (satellite) configurable ; échelle ; plein écran.
- **Mêmes filtres que la liste** (état partagé) ; la carte et la liste se synchronisent (clic sur un point → fiche ; « voir sur la carte » depuis la liste).
- Affichage des établissements dont la **position est validée** ; regroupement automatique (clusters) ; **couleur** par secteur, type ou statut (légende, choix de l'utilisateur) ; pop-up avec nom, matricule, type, ordre, statut, lien vers la fiche.
- Chargement **par emprise** (la requête ne ramène que les points de la vue, jusqu'à ~5 000 points, avec clustering côté serveur au-delà).
- Bouton **« Ma position »** (géolocalisation de l'appareil) ; compteur « N établissements sans position validée dans le résultat » avec lien pour les lister.
- Outils (barre latérale ou menu flottant) : mesure de distance (§6), proximité (§7), dessin d'une zone (cercle/rectangle) servant de filtre.

## 6. Outils de distance
| Outil | Fonctionnement |
|---|---|
| **Mesure entre deux points** | Toucher/cliquer deux points sur la carte, ou saisir deux couples de coordonnées → distance en **mètres/kilomètres** ; possibilité d'ajouter des points pour obtenir un **trajet polyligne** avec **distance totale** |
| **Distance entre deux établissements** | Choisir A et B (recherche par nom/matricule ou clic sur la carte) → distance, segment tracé, les deux fiches résumées |
| **Matrice de distances** | Sélectionner de 2 à 20 établissements (liste ou carte) → tableau croisé de distances, **exportable** |
- **Nature de la distance** : à **vol d'oiseau** (formule de Haversine, rayon terrestre moyen 6 371,0088 km), précision indiquée à l'écran (« distance en ligne droite »). La **distance par la route** n'est pas incluse au module 1 (option future via un service d'itinéraire).
- Calcul fait côté **serveur** (référence) ; l'interface peut afficher un aperçu en direct côté client pendant le dessin.

## 7. Recherche de proximité
### 7.1 Trois façons de définir le centre
1. **Autour d'un établissement** (depuis sa fiche, la liste ou la carte).
2. **Autour d'un point quelconque** : clic/toucher sur la carte, coordonnées saisies, ou point déplaçable.
3. **Autour de ma position** : géolocalisation du navigateur (consentement demandé ; précision affichée ; position **non enregistrée**, utilisée uniquement pour la requête). Fonctionne sur téléphone (HTTPS requis).

### 7.2 Paramètres
- **Rayon** : curseur de 0,1 à 50 km ; valeur par défaut **1 km** (configurable : `proximite.rayon_defaut_km`).
- Filtres combinables : secteur public/privé, ordre, type, sous-système, statut, etc. Par défaut, les établissements **fermés** et **clandestins** sont **exclus** (case à cocher pour les inclure).
- Résultat **trié du plus proche au plus éloigné**.

### 7.3 Résultat
- **Liste** : nom, matricule, type, ordre, secteur, statut, **distance** (m ou km), indicateur « hors de votre périmètre » ; **carte** avec le **cercle** du rayon et les établissements trouvés.
- **Compteurs de transparence** : « N établissements trouvés », et le nombre d'établissements **sans position GPS validée** dans l'**arrondissement** et dans le **département** du centre (les deux sont affichés) : ils ne peuvent pas être détectés. Pour un point libre ou « ma position », l'arrondissement est celui de l'établissement localisé le plus proche (approximation signalée). Un résultat vide n'est jamais présenté comme « aucun voisin » sans ce rappel.
- **Export CSV/Excel** de la liste (avec le centre, le rayon, la date).

### 7.4 Exception au cloisonnement (décision D19)
La vérification de proximité voit les établissements de **toutes les directions** afin de détecter la concurrence réelle. Pour que cette exception reste limitée :
- Elle exige la permission `proximite.verifier` (créateurs de dossiers, validateurs, directeurs, consultation, super-administrateur ; **pas** le compte établissement).
- Pour un établissement **hors du périmètre** de l'utilisateur, la réponse ne contient que : **nom, matricule, type, ordre, secteur, sous-système, statut, position (pour l'affichage), distance**. Aucune coordonnée de contact, aucun fondateur, aucun lien vers la fiche, aucune donnée de profil.
- Pour un établissement **dans le périmètre**, les informations habituelles et le lien vers la fiche sont fournis.
- Chaque requête est **journalisée** (utilisateur, type de centre, centre arrondi à 3 décimales — ou, pour « ma position », le seul arrondissement approximatif —, rayon, nombre de résultats) et **limitée en débit** (ex. 60 requêtes/minute, et **10 recherches par jour et par compte**, réglable : `app.proximite.recherches_par_jour`) pour empêcher de reconstituer le répertoire par balayage.
- L'export des lignes hors périmètre contient seulement ces colonnes minimales.

### 7.5 Alerte automatique dans le dossier d'immatriculation
- Dès qu'une position est saisie ou proposée pour un dossier, le système lance une **vérification de proximité** (rayon par défaut, tous secteurs, établissements actifs).
- Affichage immédiat : « **N établissements à moins de 1 km** » avec la liste et la carte ; **non bloquant** (configurable : exécution obligatoire avant soumission, `proximite.obligatoire_avant_soumission`, défaut non).
- Le résultat est **enregistré avec le dossier** (`verification_proximite` : date, centre, rayon, résultats minimaux, utilisateur) pour que le **validateur** le voie à l'écran de validation, avec zone de commentaire. Il peut être **relancé** (nouvelle position, autre rayon).
- Si aucune position n'est disponible : indicateur « Vérification de proximité non effectuée ».
- Si l'établissement est **privé**, l'écran met en avant les voisins **privés** de même type et sous-système (concurrence directe), sans masquer les autres.
- Aucune décision n'est automatique : l'outil informe, l'humain décide.

## 8. Aspects techniques
- **Position courante** : copie dénormalisée `latitude_courante`, `longitude_courante` (DECIMAL(9,6), index composite) sur `etablissement`, mise à jour à chaque validation de position ; colonne `POINT` + index spatial si MariaDB le permet.
- **Requête de rayon** : pré-filtre par **rectangle englobant** (index) puis **Haversine** exact (`ST_Distance_Sphere` si disponible, sinon formule SQL) ; arrondi d'affichage à 10 m.
- **Performance** : rayon ≤ 50 km sur 10 000 établissements < 500 ms ; recherche filtrée < 1 s (US-038) ; carte avec clustering.
- **Tests** : `referentiels/tests/distances_cases.csv` (distances de référence) ; cas limites : point exactement sur le rayon, établissement sans position, établissement du même point (distance 0), rayon minimal ; tests d'autorisation de l'exception (champs masqués hors périmètre) ; test de limitation de débit.
- **Vie privée** : la position de l'utilisateur n'est jamais stockée ; elle est transmise en HTTPS, utilisée pour la requête, puis oubliée : le journal garde seulement l'arrondissement approximatif, jamais de coordonnées. Pour les autres centres, il garde le centre arrondi à 3 décimales.
