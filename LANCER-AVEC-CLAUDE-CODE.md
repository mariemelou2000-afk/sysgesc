# Lancer le projet avec Claude Code — procédure pas à pas

## 0. Prérequis sur ta machine
- Un compte Claude avec accès à Claude Code (abonnement Pro, Max, Team ou Enterprise) ou un compte Console (API).
- Un terminal. Sous Windows : installer **Git for Windows** (recommandé) ou utiliser **WSL**.
- Pour que l'agent puisse tester son code : **PHP 8.3** (extensions intl, gd ou imagick, zip, xml, mbstring, pdo_mysql, sodium), **Composer**, **Node.js**, **MariaDB**, **Git**.

## 1. Installer Claude Code
- macOS, Linux, WSL : `curl -fsSL https://claude.ai/install.sh | bash`
- Windows PowerShell : `irm https://claude.ai/install.ps1 | iex`
- Alternatives : `brew install --cask claude-code` (macOS), `winget install Anthropic.ClaudeCode` (Windows).
Ouvre ensuite un **nouveau terminal** et vérifie : `claude --version`.

## 2. Préparer le dépôt
```
mkdir minesec-etablissements && cd minesec-etablissements
# dézipper ici le contenu de l'archive (AGENTS.md, CLAUDE.md, docs/, referentiels/, .claude/...)
git init
git add .
git commit -m "Spécification du module 1"
```
Crée aussi un dépôt distant privé (GitHub, GitLab…) et pousse-y le projet : c'est ta sauvegarde.

## 3. Premier lancement
```
cd minesec-etablissements
claude
```
- Connecte-toi (navigateur) si c'est la première fois ; pour changer de compte : `/login`.
- Accepte la confiance du dossier (Claude Code te le demande une fois).
- **Vérifie le chargement des instructions** : tape `/context all` et contrôle que `CLAUDE.md` et `AGENTS.md` figurent dans « Memory files ». Sinon, signale-le avant d'aller plus loin.
- Garde le mode de permissions **Manuel** (par défaut) au début : l'agent te demande avant chaque modification et commande non autorisée.

## 4. Premier message : comprendre, sans rien coder
Passe en **mode Plan** (touche Maj+Tab pour faire défiler les modes ; l'indicateur s'affiche en bas) puis envoie :
```
Lis AGENTS.md puis les documents de démarrage (01, 02, 05 et le jalon 0 de docs/11-backlog.md).
Ne modifie aucun fichier et ne lance aucune commande.
Produis : 1) un résumé de ta compréhension en 15 lignes ; 2) les ambiguïtés ou contradictions
que tu as trouvées ; 3) ton plan détaillé du jalon 0 (arborescence, versions des paquets,
commandes). Attends ma validation.
```
Relis. Corrige l'agent maintenant si une règle clé manque (matricule immuable, cloisonnement, listes modifiables, bilingue, mobile first).

## 5. Exécuter le jalon 0
1. Valide le plan.
2. Lance : `/jalon 0`
3. Laisse travailler en Manuel ; lis ce qu'il propose avant d'accepter.
4. À la fin : lance **toi-même** les tests, ouvre l'application dans le navigateur, regarde `git log` et `git diff`.
5. Lance `/revue 0` pour une relecture critique, puis corrige.
6. Demande à l'agent de compléter la section « Commandes » de `CLAUDE.md` (installation, tests, lancement).

## 6. Enchaîner les jalons
Pour chaque jalon N (1 à 9) :
1. `/clear` (nouveau contexte propre) ou ferme et relance `claude`.
2. Pour N = 2 et 4 : passe en **mode Plan**.
3. `/jalon N` → plan → ta validation → implémentation → tests.
4. Vérifie toi-même les points sensibles (tableau ci-dessous).
5. `/revue N` → corrections → commit → `git push`.

| Jalon | À vérifier toi-même |
|---|---|
| 1 | 10 régions, 58 départements, 353 arrondissements chargés ; un changement de code crée une version de codification |
| 2 | Un compte DESG ne voit rien de la DESTP ; tests « refusé » présents |
| 4 | **Relis le service du matricule** ; les 6 cas de `referentiels/tests/` passent ; l'`UPDATE` direct en base est refusé |
| 5 | Importe un vrai extrait de ton fichier Excel |
| 6 | Parcours d'inscription d'un établissement ; accès coupé dès que le statut n'est plus « ouvert et fonctionnel » |
| 7 | Proximité depuis « ma position » sur ton téléphone ; alerte de voisinage dans un dossier |

## 7. Bonnes pratiques
- **Un jalon, une session.** `/clear` entre deux jalons ; `/compact` si la conversation s'alourdit ; `/resume` pour reprendre une session.
- **Choix du modèle** (`/model`) : le plus capable de ton abonnement pour les jalons 2 et 4 ; un modèle plus léger suffit pour écrans, référentiels et import.
- **Les règles écrites dans `CLAUDE.md` guident l'agent mais ne sont pas contraignantes.** Les protections qui comptent (pas de lecture de `.env`, pas de `git push`, confirmation avant modification de la spécification) sont dans `.claude/settings.json`.
- Ne passe pas en `bypassPermissions` hors d'un conteneur ou d'une machine virtuelle.
- Si l'agent répète une erreur : demande-lui d'ajouter la règle à `CLAUDE.md`, ou vérifie avec `/doctor prompt-audit` qu'aucune instruction ne se contredit.
- Surveille ta consommation avec `/usage`.
- Mets à jour `docs/12` (section E) à chaque décision technique, avec ton accord.

## 8. Si quelque chose ne marche pas
- `claude` introuvable : rouvre le terminal ; relance l'installation ; `/doctor` pour diagnostiquer.
- Les instructions ne semblent pas suivies : `/context all` (vérifier « Memory files »), puis `/memory`.
- Une commande `/jalon` n'apparaît pas : vérifie que `.claude/commands/jalon.md` est présent à la racine du projet et relance `claude` depuis ce dossier.
