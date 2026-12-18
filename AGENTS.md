# Consignes pour les IA (Claude, Codex)

## Git

- Travailler uniquement sur la branche `dev`, jamais sur `main`.
- Avant toute modification, lancer `git pull --rebase` : chaque mise en
  production fait avancer `dev` sur GitHub.
- Si un push est refusé, relancer `git pull --rebase`, puis `git push`.
- Ne jamais faire de `push --force`, ni de `git pull` sans `--rebase`.
