---
description: Revue critique d'un jalon terminé (sans rien modifier)
argument-hint: <numéro du jalon>
---
Fais une **revue critique** du jalon $ARGUMENTS. **Ne modifie aucun fichier.**

1. Relis les stories et les critères d'acceptation du jalon dans `docs/11-backlog.md`, puis compare avec le code réellement livré (`git log`, `git diff` depuis le début du jalon).
2. Pour chaque critère d'acceptation : satisfait / partiel / non satisfait, avec le fichier et la ligne de preuve.
3. Vérifie en particulier : autorisations côté serveur (Voters) avec tests « autorisé » et « refusé » ; matricule immuable (garde applicative + trigger) ; aucune liste de choix codée en dur ; audit des écritures ; textes FR/EN sans chaîne en dur ; écrans utilisables à 360 px ; aucun secret dans le dépôt ; messages génériques pour tout ce qui touche à l'inscription des établissements.
4. Signale toute dérive par rapport à `docs/` et à `AGENTS.md`, et tout code hors périmètre du jalon.
5. Conclus par une liste priorisée de corrections (bloquantes / importantes / mineures).
