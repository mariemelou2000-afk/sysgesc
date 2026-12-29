# Procès-verbal de recette du module 1

Scénarios de référence de `docs/11`, exécutés le 29/12/2026 sur le poste de développement (Windows, PHP 8.3, MariaDB 11.4), avec les **listes livrées** dans `referentiels/`. Les actions jugées passent par l'API, avec un compte de chaque rôle concerné. Ces essais sont **automatiques** : aucune personne du ministère ne les a encore refaits à l'écran.

**Données préparées directement dans la base**, et non saisies dans la plateforme :
- scénarios 5, 7 et 10 : les établissements de départ ;
- scénario 9 : les établissements à filtrer, leurs équipements et les positions des établissements déjà enregistrés ;
- scénario 11 : le retrait du chef, pour le cas « sans chef enregistré ».

**Résultat : 10 scénarios sur 11 réussis. Le scénario 8 est réussi en simulation ; il reste à faire sur de vrais téléphones.**

| N° | Scénario | Résultat | Ce qui a été constaté |
|---|---|---|---|
| 1 | Alpha Academy | **Réussi** | Matricule `5EM2GSBD114527126` : `5EM2GSBD11`, puis 4527 et 126. Validation refusée tant que la séquence n'est pas en service. Attestation Word générée ; scan signé reçu |
| 2 | Technique multi-natures | **Réussi**, voir constat 1 | Code `TE`. Spécialité agricole absente, puis proposée après l'extension. Matricule inchangé. La personne qui saisit l'extension ne peut pas l'appliquer |
| 3 | Combinaison sans règle | **Réussi** | Validation refusée, avec le code manquant. Réussie après l'ajout de la règle. Le refus n'a consommé aucun numéro |
| 4 | Passage au polyvalent | **Réussi** | Fiche minimale de huit champs pour la DESTP. Après application : direction DESTP, DESG prévenue et en lecture seule, matricule inchangé |
| 5 | Cloisonnement | **Réussi** | Ni la liste, ni la fiche, ni la modification, ni l'export ne montrent un établissement d'un autre secteur ou d'une autre direction |
| 6 | Import | **Réussi** | Modèle téléchargé et rempli : 475 créations, 20 anomalies et 5 lignes hors périmètre refusées. Second passage : aucun doublon. Séquence confirmée à 3475, matricule suivant 3476 |
| 7 | GPS et photos | **Réussi** | Position proposée, puis validée. Une photo validée, une rejetée avec motif obligatoire. Seule la photo validée est visible |
| 8 | Bilingue et mobile | **Réussi en simulation** | Parcours complet en français puis en anglais, écran de 360 px, réseau 3G et processeur ralentis. Aucune clé de traduction affichée. Attestation bilingue. **À refaire sur de vrais téléphones** : [telephones.md](telephones.md) |
| 9 | Consultation et proximité | **Réussi** | Trois filtres combinés dans un département, carte et export Excel concordants. Voisin d'une autre direction trouvé à 1 km, avec les champs minimaux ; le validateur voit le résultat. « Ma position » reste à essayer sur téléphone |
| 10 | Enseignement normal | **Réussi** | La DEN crée un niveau et une option, l'ENIEG déclare la classe. Niveau et spécialité du technique refusés à la DEN |
| 11 | Compte établissement | **Réussi** | Compte créé pour un public et un privé. Statut « fermé » : session coupée aussitôt, connexion, création et réinitialisation refusées. Accès rétabli à la réouverture. Six essais erronés : blocage et alerte. Sans chef enregistré : demande manuelle |

## Constats
1. **Aucune spécialité agricole dans la liste livrée.** `referentiels/specialites.csv` n'en classe aucune en « Agricole ». Un établissement agricole peut être immatriculé, mais ne peut déclarer aucune spécialité. Pour l'essai, le super-administrateur en a créé une. **À fournir par la DESTP.**
2. **Fichiers non compressés par le serveur** : corrigé (US-082). À contrôler chez l'hébergeur, voir [le guide d'installation](../exploitation/1-installation.md).

## Mesures
| Exigence | Demandé | Mesuré sur le poste de développement |
|---|---|---|
| Recherche, listes et carte, 10 000 établissements | moins de 1 s | 0,6 s au plus |
| Rayon de 50 km, 2 000 voisins | moins de 500 ms | 81 ms |
| Attestation | moins de 5 s | 0,3 s |
| Premier écran utilisable, 3G simulée | moins de 3 s | 2,5 à 2,9 s |
| JavaScript initial, compressé | moins de 300 Ko | environ 150 Ko |

Ces mesures sont à refaire une fois le site en ligne : un hébergement mutualisé peut être plus lent.

## Refaire cette recette
| Scénarios | Commande |
|---|---|
| 1 à 7, 9 à 11 | `composer test:recette` |
| 8 et premier affichage | `npm run build`, puis `npm run test:recette` |
| Mesures sur 10 000 établissements | `php -d memory_limit=1G vendor/bin/phpunit tests/Volume` |

## Acceptation
☐ Accepté  ☐ Accepté avec réserves  ☐ Refusé

Nom, fonction, date et signature :
