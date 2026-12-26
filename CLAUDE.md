@AGENTS.md

## Claude Code

- Travaille **un jalon à la fois** avec la commande `/jalon <numéro>` ; fais relire le travail avec `/revue <numéro>`.
- **Mode Plan obligatoire** avant d'écrire du code pour les jalons 2 (permissions) et 4 (matricule, workflow, attestation) : propose le plan, attends la validation.
- Les fichiers `docs/`, `referentiels/`, `AGENTS.md` et `CLAUDE.md` sont la **spécification** : ne les modifie pas sans le dire. Seuls `docs/12-decisions-et-questions-ouvertes.md` (journal des décisions, section E) et les commentaires `[À CONFIRMER]` se mettent à jour en cours de route, après accord.
- Lance les tests (`composer test`, `npm test`) **avant** chaque commit ; un commit par story, message au format `US-xxx : résumé`.
- Quand tu crées les commandes du projet (installation, tests, lancement), ajoute-les à la section « Commandes » ci-dessous.

## Commandes
(à compléter au jalon 0 : installation, base de données, tests PHP, tests front, lancement local)
