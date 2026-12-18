# Site des Planeurs de Puivert

| Site | Adresse | Branche |
|---|---|---|
| public | https://planeur-puivert.fr | `main` |
| dev (essais) | https://dev.planeur-puivert.fr | `dev` |

## Modifier le site avec une IA

Il faut un compte GitHub avec accès en écriture à ce dépôt.

1. Ouvrir https://claude.ai/code, choisir ce dépôt et la branche `dev`.
2. Demander la modification, avec ses propres mots.
   L'IA commite et pousse toute seule sur `dev`.
3. Attendre environ une minute, puis vérifier sur le site de dev.
4. Recommencer jusqu'à être satisfait.
5. Dire « Monte en version 0.6.0 » (avec le bon numéro).
6. Dire « Mets en production », puis vérifier le site public.

## Avec Codex

- **Sur son ordinateur** : ouvrir le dépôt sur la branche `dev`, puis suivre
  les mêmes étapes à partir de la 2. Pour la mise en production, il faut `gh`
  installé et connecté à GitHub.
- **Dans le cloud** : Codex peut proposer une pull request au lieu de pousser.
  La diriger vers `dev`, jamais vers `main`, et la fusionner dans GitHub.
  Mettre ensuite en production avec le bouton, comme ci-dessous.

## Si l'IA ne peut pas mettre en production

Dans GitHub : **Actions** → **Mettre en production** → **Run workflow**,
laisser la branche `main`, valider.

## Pour aller plus loin

- `AGENTS.md` : les consignes suivies par les IA (Claude et Codex).
- `DEPLOIEMENT.md` : le fonctionnement détaillé du déploiement.
