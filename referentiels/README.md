# Référentiels — mode d'emploi

Tous ces fichiers sont des **données initiales** à charger par fixtures idempotentes (clé : `code`). Après le chargement, ils deviennent **modifiables par le super-administrateur** (aucune liste n'est figée dans le code). Encodage UTF-8, séparateur virgule, fin de ligne LF.

## Sources
- **Document « Code d'immatriculation des établissements »** (scan fourni) : régions, départements, arrondissements et codes du matricule.
- **Questionnaire statistique Excel** (`DONNES_STATISTIQUES_ENS_SECONDAIRE.xlsx`) : spécialités, types de locaux, listes de choix.
- **Spécimen d'attestation** et **demande d'immatriculation** : libellés, directions, cas de test.

## Fichiers
| Fichier | Contenu | Pilote le matricule ? |
|---|---|---|
| `regions.csv` | 10 régions, code matricule (1 chiffre), code statistique Excel | oui |
| `departements.csv` | 58 départements, code 2 caractères | non (voir note) |
| `arrondissements.csv` | 353 arrondissements, code 3 caractères | **oui** (premier bloc du matricule) |
| `ordres.csv` | ordres + secteur public/privé + code matricule (1 ou 2) | oui |
| `types_enseignement.csv`, `branches.csv`, `regles_code_type.csv` | types, branches DEN, codes du type (GS, TC, TI, TE, TP, TA, TN, W) | oui |
| `sous_systemes.csv`, `modes_fonctionnement.csv`, `cycles.csv` | codes F/A/B, D/E, 10/01/11 | oui |
| `natures_techniques.csv`, `specialites.csv` | natures du technique ; 95 spécialités du fichier Excel | non |
| `familles_niveaux.csv`, `types_enseignement_familles.csv`, `niveaux.csv`, `options_enseignement_general.csv` | familles de niveaux (général, technique, normal) et leur lien avec les types ; niveaux (colonne `famille`) ; options (séries) du général. Un polyvalent cumule les familles général et technique ; les niveaux du normal sont **proposés** (1ère à 3ème année) et à valider | non |
| `delegations_referentiels.csv` | **délégation** de la gestion des référentiels d'une famille à une direction (par défaut : la DEN gère le normal) | non |
| `directions.csv`, `statuts_etablissement.csv`, `raisons_non_fonctionnel.csv`, `regimes.csv`, `zones.csv` | listes de gestion | non |
| `types_acte.csv`, `types_extension.csv`, `types_pieces.csv`, `categories_media.csv` | actes, pièces, médias | non |
| `types_locaux.csv`, `commodites_profil.csv`, `listes_diverses.csv` | profil : locaux et commodités | non |
| `alias_geographiques.csv` | correspondances de graphies Excel → référentiel | — |
| `tests/` | cas de test du matricule (valides et erreurs) | — |

## Anomalies et points à vérifier (transcription de scans)
Les colonnes `a_verifier` et `note` signalent les cas douteux. Principaux points :
1. **Alphabet de codage** des départements et arrondissements : `C E H I J K L M N Q R S U V X Y` (dans cet ordre, selon le rang dans la liste). La lettre `I` majuscule se confond avec `l` ou `1` sur les scans : **tous les codes contenant I sont à relire**.
2. **Mayo-Rey** : le scan donne `1D` mais ses arrondissements utilisent `1I…` et la séquence donne `1I`. Proposé : `1I`.
3. **Bibemi** : le scan donne `1CB` ; la séquence donne `1CE`. Proposé : `1CE`. **À valider à l'import** : si des matricules existants commencent par `1CB`, adapter le référentiel.
4. Orthographes (`Pohri`/`Porhi`, `Motcheboum`) et rattachement d'`Abo` : à vérifier.
5. Le code du **département** n'entre pas dans le matricule : seul le code de l'**arrondissement** (3 caractères, dont les deux premiers sont normalement ceux du département) y figure. Ne pas imposer en dur « le code d'arrondissement commence par le code du département » (avertissement seulement).
6. Les codes **statistiques du fichier Excel** (régions 1 à 10, codes à 6 chiffres) sont **différents** des codes du matricule. Ne pas les confondre ; `code_stat_excel` sert uniquement au rapprochement.
7. Le fichier Excel contient des caractères corrompus (`Ã©`, `ï¿½`) : normaliser l'encodage et les graphies avant rapprochement (voir `docs/08`).
8. `specialites.csv` : la colonne `nature_proposee` est **provisoire** (STT → COMMERCIAL, IND → INDUSTRIEL). Les spécialités agricoles (`AG-*`), `BP CF` (professionnel ?) et `TC` (tronc commun commercial et industriel, sans famille) sont à reclasser par le super-administrateur. Une spécialité peut appartenir à **plusieurs** natures.
9. `niveaux.csv` : le découpage en cycles de l'enseignement technique est à confirmer.
10. Libellés EN de la DESTP et de la DEN à valider.
11. Les libellés **anglais** de `commodites_profil`, `types_pieces`, `categories_media` et `types_extension` sont des **propositions** à valider. Les toponymes (régions, départements, arrondissements) n'ont pas de colonne EN : les noms sont identiques dans les deux langues.
12. `titre_propriete` et `superficie_m2` sont des **colonnes de `etablissement`** (demande d'immatriculation) et **non** des commodités : elles ont été retirées de `commodites_profil.csv` pour éviter le doublon. Le filtre « titre foncier présent » est calculé à partir de `titre_propriete`.
13. **Enseignement normal** : les trois niveaux (1ère à 3ème année) sont proposés d'après le demandeur ; les options/spécialités sont à **renseigner par la DEN** via la délégation. Le **niveau de recrutement** des élèves (BEPC, probatoire, baccalauréat) concerne les élèves (saisie annuelle) et **n'est pas** un paramètre de ce module.
