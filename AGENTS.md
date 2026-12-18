# Consignes pour les IA (Claude, Codex)

## Git

- Travailler uniquement sur la branche `dev`, jamais sur `main`. Si la
  session démarre sur une autre branche, lancer d'abord `git switch dev`.
- Après chaque modification terminée, commiter et pousser sur `dev` sans
  attendre qu'on le demande : le push met à jour le site de dev.
- Avant toute modification, lancer `git pull --rebase` : chaque mise en
  production fait avancer `dev` sur GitHub.
- Si un push est refusé, relancer `git pull --rebase`, puis `git push`.
- Ne jamais faire de `push --force`, ni de `git pull` sans `--rebase`.

## Montrer l'évolution des déploiements

Après chaque push sur `dev` et chaque mise en production, suivre l'action
GitHub jusqu'au bout et tenir l'utilisateur au courant :

1. Au démarrage : donner le nom de l'action et son lien. Elle peut mettre
   quelques secondes à apparaître dans `gh run list`.
2. Pendant : dire quand elle passe de « en attente » à « en cours », et
   quelle étape tourne (`gh run view <id>`).
3. À la fin : dire « réussi », avec l'adresse du site à vérifier, ou
   « échoué », avec l'erreur (`gh run view <id> --log-failed`).

Ne jamais annoncer un succès avant la fin de l'action. Si `gh` est absent ou
refusé, donner le lien de l'onglet **Actions** du dépôt.

Sites : https://dev.planeur-puivert.fr (dev), https://planeur-puivert.fr (public).

## « Monte en version M.m.p »

Exemple : « Monte en version 0.6.0 ».

1. Dans `www/index.html`, remplacer le numéro du pied de page
   (`Version M.m.p · Bêta`). Ne rien changer d'autre.
2. Commiter avec le message `Version M.m.p`, puis pousser sur `dev`.

Ne jamais changer le numéro de version sans qu'on le demande. Monter en
version ne met pas en production.

## « Mets en production »

Met à jour le site public. À faire uniquement sur demande explicite, jamais
de sa propre initiative.

1. Vérifier que tout est commité et poussé sur `dev`.
2. Lancer `gh workflow run release.yml --ref main`.
3. Montrer l'évolution de « Mettre en production », puis de « Déployer
   production ». Le site public est à jour quand la seconde est réussie.
4. Lancer `git pull --rebase` pour récupérer `dev`, recalée sur `main`.

Si `gh` est absent ou refusé, ne pas chercher à contourner : demander à
l'utilisateur de cliquer sur **Run workflow**, dans GitHub → **Actions** →
**Mettre en production** (branche `main`).
