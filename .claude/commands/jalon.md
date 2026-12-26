---
description: Exécuter un jalon du backlog (plan d'abord, puis une story à la fois)
argument-hint: <numéro du jalon, ex. 0>
---
Tu travailles sur le **jalon $ARGUMENTS** de `docs/11-backlog.md`.

1. Relis `AGENTS.md`, puis lis les stories de ce jalon et **uniquement** les documents que la table « Jalon → documents à lire » (AGENTS.md §2) indique pour lui.
2. Liste les points `[À CONFIRMER]` et les hypothèses de `docs/12` qui touchent ce jalon.
3. Produis un **plan** : arborescence, migrations, ordre des stories, tests, risques. **Arrête-toi et attends ma validation avant d'écrire du code.**
4. Après validation, implémente **une story à la fois**, avec ses tests (cas autorisé et cas refusé pour tout droit d'accès). Respecte les critères d'acceptation (CA) mot pour mot.
5. Lance les tests et corrige jusqu'à ce qu'ils passent. Un commit par story, message `US-xxx : résumé`.
6. Ne code rien qui appartienne à un autre jalon. Si une règle manque ou se contredit, ne tranche pas en silence : pose la question, ou applique l'hypothèse documentée en la rendant configurable.
7. Termine par un résumé : stories terminées, tests passés, ce qui reste, risques, décisions à consigner dans `docs/12`.
