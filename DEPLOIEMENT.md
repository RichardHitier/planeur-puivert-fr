# Déploiement du site

## Principe

| Action | Effet |
|---|---|
| push sur la branche `dev` | `www/` du dépôt est envoyé dans `dev/www/` sur le serveur |
| bouton **Mettre en production** | fusionne `dev` dans `main`, puis envoie `www/` dans `www/` sur le serveur |
| push direct sur `main` | interdit (règle de protection) |
| pull request vers `main` depuis une autre branche que `dev` | bloquée (contrôle `source-dev`) |

Structure attendue sur le serveur (chemins relatifs au dossier d'arrivée de la connexion SFTP) :

```
prive/        données de production (jamais touchées par le déploiement)
www/          site de production
dev/prive/    données de test (jamais touchées par le déploiement)
dev/www/      site de dev
```

Le déploiement synchronise le dossier exactement : un fichier supprimé du dépôt
est aussi supprimé sur le serveur, dans `www/` ou `dev/www/` uniquement.

## Mettre en production

1. Onglet **Actions** du dépôt.
2. Dans la liste de gauche, **Mettre en production**.
3. **Run workflow**, laisser la branche `main`, valider.

Le workflow échoue sans rien faire si `dev` ne contient rien de nouveau.
Après la fusion, le déploiement se poursuit dans le workflow **Déployer production**.

Pour redéployer `main` sans rien fusionner : **Déployer production → Run workflow**
sur `main`.

> Le bouton utilise la version de `release.yml` présente sur `main` au moment du
> clic : une modification de ce fichier faite sur `dev` ne sert qu'à partir de la
> mise en production suivante.

## Suivre une mise en production

Dans l'onglet **Actions**, deux lignes apparaissent l'une après l'autre :

1. **Mettre en production** : la fusion de `dev` dans `main` (une dizaine de secondes) ;
2. **Déployer production** : l'envoi des fichiers dans `www/` (environ 30 secondes).

La production est à jour quand **Déployer production** est vert. Une ligne
**Garde main** en échec ou en « Action required » peut apparaître au même
moment : elle est sans conséquence (la pull request était déjà fusionnée quand
elle a démarré). Ne pas cliquer sur « Approve ».

## Fichiers

| Fichier | Rôle |
|---|---|
| `.github/workflows/deploy.yml` | envoi SFTP commun (appelé par les autres) |
| `.github/workflows/dev.yml` | push sur `dev` → `dev/www/` |
| `.github/workflows/release.yml` | le bouton : fusion `dev` → `main`, puis lance `prod.yml` |
| `.github/workflows/prod.yml` | déploie `main` dans `www/` (lancé par le bouton, par une fusion faite dans GitHub, ou à la main pour redéployer) |
| `.github/workflows/guard.yml` | contrôle `source-dev` : seule `dev` peut aller dans `main` |
| `.github/rulesets/protection-main.json` | règle de protection de `main`, à importer dans GitHub |

## Configuration à faire une fois

### 1. Secrets

**Settings → Secrets and variables → Actions → New repository secret**

| Secret | Obligatoire | Contenu |
|---|---|---|
| `SFTP_HOST` | oui | nom du serveur SFTP |
| `SFTP_USER` | oui | identifiant SFTP |
| `SFTP_PASSWORD` | si pas de clé | mot de passe SFTP |
| `SFTP_KEY` | si pas de mot de passe | clé SSH privée (contenu complet du fichier) |
| `SFTP_PORT` | non | port, 22 par défaut |
| `SFTP_KNOWN_HOSTS` | conseillé | empreinte du serveur, sortie de `ssh-keyscan NOM_DU_SERVEUR` |

### 2. Autoriser le bouton à créer la pull request

**Settings → Actions → General → Workflow permissions** :
- laisser **Read repository contents and packages permissions** (lecture seule par
  défaut) : `release.yml` demande lui-même les droits d'écriture dont il a besoin ;
- cocher **Allow GitHub Actions to create and approve pull requests** : sans cette
  case, GitHub interdit au bouton de créer la pull request `dev` → `main`.

### 3. Protéger `main`

**Settings → Rules → Rulesets → New ruleset → Import a ruleset**, choisir
`.github/rulesets/protection-main.json`, puis **Create**.

La règle interdit le push direct, le force-push et la suppression de `main`,
impose une pull request et le contrôle `source-dev`. Personne n'a d'exception,
administrateur compris.

> Dans un dépôt **privé**, GitHub n'applique les règles de protection qu'avec un
> compte payant (GitHub Pro). Avec un compte gratuit, la règle ne s'importe pas
> ou n'est pas appliquée, et l'interdiction de pousser sur `main` reste une
> convention.

### 4. Préparer le serveur

Créer `dev/prive/` avec son propre `config.php` (et les autres fichiers privés
utiles), pour que la dev ne travaille jamais sur les données de production.
Faire pointer un sous-domaine (par exemple `dev.`) vers `dev/www/`.
