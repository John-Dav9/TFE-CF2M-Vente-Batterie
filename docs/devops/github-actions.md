# Intégration continue GitHub Actions

[Retour à l'accueil](../../README.md) · [Stack Docker](docker-setup.md) · [ADR 0005 (préproduction)](../architecture/decisions/0005-preproduction.md)

Fichiers concernés : `.github/workflows/ci.yml` (workflow « CI », jobs `qualite`, `tests`, `image`), `.github/workflows/deploy.yml` (workflow « Deploy », environnement `preprod`) et `.github/dependabot.yml`.

Ce document décrit la CI (PR 13a, durcie en PR 13c : audit importmap avec nouvelles tentatives, image MariaDB épinglée par empreinte), le job `image` et le workflow `deploy` (PR 13d, voir ADR 0005, décisions 10 et 11). La procédure côté serveur est dans [vps-preprod.md](vps-preprod.md).

## Déclencheurs

| Événement | Effet |
| --- | --- |
| `push` sur `main` | Exécution de la CI après fusion |
| `pull_request` vers `main` | Exécution de la CI sur chaque pull request |
| `workflow_dispatch` | Lancement manuel depuis l'onglet « Actions » |

Le workflow `deploy.yml` a ses propres déclencheurs (voir « Workflow `deploy` ») : il se lance à la fin d'une exécution de « CI » réussie sur `main`.

Les branches `feature/NN-…` ne déclenchent rien au `push` : elles sont contrôlées par leur pull request, ce qui évite une double exécution. Une branche sans pull request n'est donc pas testée sur GitHub.

Une seule exécution est active par pull request (ou par branche pour `push` et `workflow_dispatch`) : une nouvelle exécution annule la précédente encore en cours (`concurrency`).

Permissions : `contents: read` par défaut. Le job `image` ajoute `packages: write` (push GHCR, seulement sur `main`). Aucun job de `qualite` ni de `tests` n'écrit sur le dépôt ni ne lit de secret : la base du job `tests` utilise des identifiants factices (`ci_password`, `ci_root_password`) propres à une base éphémère détruite avec le job. Le job `image` utilise le seul jeton `GITHUB_TOKEN` (`secrets.GITHUB_TOKEN`) ; aucun secret de déploiement n'est lu par la CI.

## Jobs

Variables communes : PHP `8.5`, extensions `intl, pdo_mysql, gd, zip, mbstring, ctype, iconv`.

### Job `qualite` (Qualité : lint, audit, PHPStan, CS)

Sans base de données, `ubuntu-latest`, délai maximal 20 minutes.

| # | Étape | Commande ou action |
| --- | --- | --- |
| 1 | Récupérer le code | `actions/checkout` (identifiants non persistés) |
| 2 | Installer PHP | `shivammathur/setup-php` (PHP 8.5, `coverage: none`, Composer 2, `memory_limit=1G`) |
| 3 | Vérifier WebP dans GD | `php -r` : échoue si `gd_info()["WebP Support"]` est faux (requis par LiipImagine) |
| 4 | Repérer le cache Composer | `composer config cache-files-dir` |
| 5 | Cache Composer | `actions/cache`, clé liée à `composer.lock` et à la version PHP |
| 6 | Valider `composer.json` | `composer validate --strict --no-check-publish` |
| 7 | Installer les dépendances | `composer install --no-interaction --no-progress --prefer-dist` |
| 8 | Audit Composer | `composer audit --locked` |
| 9 | Audit importmap | `php bin/console importmap:audit`, avec nouvelles tentatives (voir ci-dessous) |
| 10 | Lint du conteneur | `php bin/console lint:container` |
| 11 | Lint Twig | `php bin/console lint:twig templates/` |
| 12 | Lint YAML | `php bin/console lint:yaml config/` |
| 13 | Mapping Doctrine | `php bin/console doctrine:schema:validate --skip-sync` (mapping seul, sans base) |
| 14 | Préparer le conteneur de test | `APP_ENV=test php bin/console cache:warmup` (requis par PHPStan) |
| 15 | PHPStan | `composer phpstan -- --no-progress --error-format=github` (niveau 8, annotations sur la PR) |
| 16 | PHP-CS-Fixer | `composer cs-check` (aucune modification, échec si un écart existe) |

#### Audit importmap : tentatives et tolérance

L'auditeur interroge l'API GitHub sans jeton ; les IP partagées des exécuteurs dépassent souvent la limite. L'étape 9 (`importmap:audit`, shell `bash {0}`) fonctionne ainsi :

- jusqu'à **4 tentatives**, avec une attente de 30 s, 60 s puis 90 s entre elles ;
- une erreur d'**accès à l'API** (HTTP 403, 429 ou 5xx, résolution DNS, connexion ou délai dépassé) est tolérée après la quatrième tentative : avertissement `::warning::`, l'étape passe ;
- toute autre sortie non nulle (vulnérabilité détectée, erreur inattendue) **fait échouer** l'étape immédiatement.

Le filtrage repose sur le texte de sortie de la commande : une évolution de son message d'erreur peut faire basculer une panne d'API en échec (ou l'inverse). À surveiller lors des mises à jour de `symfony/asset-mapper`.

### Job `tests` (Tests : PHPUnit et couverture)

Délai maximal 30 minutes. Service `mariadb:11.4`, image épinglée par empreinte (`mariadb:11.4@sha256:…`, version 11.4.14 au 2026-12-12) :
- variables `MARIADB_DATABASE: app_test`, `MARIADB_USER: app`, `MARIADB_PASSWORD` et `MARIADB_ROOT_PASSWORD` factices ;
- port `3306` publié sur l'hôte du runner ;
- contrôle de santé `healthcheck.sh --connect --innodb_initialized` (intervalle 10 s, 10 tentatives).

Variable d'environnement du job : `DATABASE_URL=mysql://app:ci_password@127.0.0.1:3306/app?serverVersion=11.4.0-MariaDB&charset=utf8mb4`. Elle remplace celle de `.env`, qui pointe vers l'hôte `database` du compose de dev.

| # | Étape | Commande ou action |
| --- | --- | --- |
| 1 | Récupérer le code | `actions/checkout` |
| 2 | Installer PHP avec pcov | `setup-php` (`coverage: pcov`, `pcov.directory=src`) |
| 3 | Repérer et restaurer le cache Composer | comme le job `qualite` |
| 4 | Installer les dépendances | `composer install --no-interaction --no-progress --prefer-dist` |
| 5 | Migrations sur la base de test | `php bin/console doctrine:migrations:migrate -n --env=test` |
| 6 | Migrations et mapping synchronisés | `php bin/console doctrine:schema:validate --env=test` (compare la base migrée au mapping) |
| 7 | PHPUnit avec couverture | `php bin/phpunit --coverage-text=var/coverage/coverage.txt --coverage-clover=var/coverage/clover.xml` |
| 8 | Résumé de la couverture | `if: always()` ; ajoute les premières lignes du rapport texte à l'onglet Summary |
| 9 | Publier le rapport | `if: always()` ; `actions/upload-artifact`, artefact `couverture` |

#### Suffixe `_test` de Doctrine

`config/packages/doctrine.yaml` fixe `dbname_suffix: '_test%env(default::TEST_TOKEN)%'`. En environnement `test`, Doctrine ajoute `_test` au nom de base : `DATABASE_URL` pointe vers `app`, les commandes et PHPUnit travaillent donc sur `app_test`. Le service MariaDB crée cette base (`MARIADB_DATABASE: app_test`) et l'utilisateur `app` n'y a accès que pour ce job. Le job part d'une base vide à chaque exécution.

#### Couverture (pcov, sans seuil)

- pcov est activé par `setup-php` dans le job `tests` seulement. L'image de dev le charge mais le laisse désactivé (voir [docker-setup.md](docker-setup.md#pcov-couverture-de-code)).
- `pcov.directory=src` : seul `src/` est mesuré (`phpunit.dist.xml` inclut `src`).
- Résultats publiés : le résumé de l'exécution (onglet Summary), et l'artefact `couverture` (`coverage.txt` et `clover.xml` de `var/coverage/`), conservé 14 jours.
- Aucun seuil bloquant : une couverture basse ne fait pas échouer la CI. Le seuil sera fixé après plusieurs mesures (ADR 0005).
- Première mesure locale, hors CI : lignes 96,2 %, méthodes 90,3 %, classes 70,3 %.

### Job `image` (images de préproduction)

Délai maximal 40 minutes. Démarre seulement si `qualite` et `tests` réussissent (`needs`). Permissions : `contents: read`, `packages: write`. Les trois images sont trois cibles du même `docker/php/Dockerfile` (voir [docker-setup.md](docker-setup.md#image-php--cibles-de-dockerphpdockerfile)).

Le job `image` est exécuté à chaque déclenchement de la CI, mais il ne pousse sur GHCR que sur un `push` vers `main` (variable `PUSH`). Une pull request construit donc les images sans les publier : une erreur de Dockerfile est détectée avant la fusion.

| # | Étape | Action ou commande |
| --- | --- | --- |
| 1 | Récupérer le code | `actions/checkout` (identifiants non persistés) |
| 2 | Nom des images | `ghcr.io/<dépôt en minuscules>` et étiquette = SHA complet du commit |
| 3 | Installer Buildx | `docker/setup-buildx-action` |
| 4 | Connexion à GHCR | `docker/login-action`, seulement si `PUSH` (`GITHUB_TOKEN`) |
| 5 | Construire `php` | `docker/build-push-action`, `target: prod`, chargé localement (`drumora-ci/php:test`) |
| 6 | Construire `nginx` | `target: nginx-prod` (`drumora-ci/nginx:test`) |
| 7 | Construire `seeder` | `target: seeder` (`drumora-ci/seeder:test`) |
| 8 | Test de fumée `php` | `lint:container`, `about` : environnement `prod`, debug désactivé ; absence de `vendor/zenstruck` et de `doctrine-fixtures-bundle` ; `expose_php = Off` |
| 9 | Test de fumée `nginx` | `nginx -t` avec `NGINX_SERVER_NAME` et `PROXY_SUBNET` factices (hôte `php` résolu localement) |
| 10 | Test de fumée `seeder` | `lint:container` en `APP_ENV=dev` (fixtures présentes) |
| 11 | Pousser `php`, `nginx`, `seeder` | seulement si `PUSH` ; étiquette = SHA ; cache `type=gha` (scope `php`) |

Les tests de fumée utilisent des variables factices (`APP_SECRET=ci-only`, base `ci`) : aucune connexion à une base réelle n'est ouverte. Les images poussées portent le SHA comme seule étiquette (pas de `latest`) ; le workflow `deploy` les référence par ce SHA.

### Workflow `deploy` (`deploy.yml`)

Déclencheurs :

| Événement | Effet |
| --- | --- |
| `workflow_run` sur « CI », `completed`, branche `main` | Déploiement du SHA de la CI, seulement si la CI a réussi et si l'événement était un `push` |
| `workflow_dispatch` (entrée `version`, SHA complet) | Déploiement ou retour arrière vers le SHA indiqué |

Un seul déploiement à la fois (`concurrency: deploy-preprod`, sans annulation en cours de route). Délai maximal 30 minutes. Le job `deploy` est rattaché à l'environnement `preprod`, qui impose ses réviseurs (approbation manuelle) : voir [vps-preprod.md](vps-preprod.md#9-github--environnement-preprod-et-secrets).

Secrets d'environnement `preprod` (jamais dans le dépôt) : `PREPROD_SSH_HOST`, `PREPROD_SSH_USER`, `PREPROD_SSH_PORT`, `PREPROD_SSH_KEY` (clé privée ed25519 dédiée), `PREPROD_SSH_KNOWN_HOSTS` (ligne `known_hosts` vérifiée). Le workflow contrôle leur présence avant de se connecter.

| # | Étape | Action |
| --- | --- | --- |
| 1 | Déterminer et valider le SHA | SHA de la CI (`workflow_run`) ou `version` (`workflow_dispatch`) ; 40 caractères hexadécimaux en minuscules |
| 2 | Vérifier les secrets | échec explicite si un des cinq secrets est vide |
| 3 | Préparer SSH | clé et `known_hosts` écrits dans `~/.ssh` avec `umask 077` |
| 4 | Déployer | `ssh` avec `StrictHostKeyChecking=yes`, `IdentitiesOnly`, `BatchMode` : commande distante `deploy <SHA>` |
| 5 | Nettoyer | suppression de la clé et du `known_hosts` (`if: always()`) |

La commande envoyée est toujours `deploy <SHA>`, y compris pour un retour arrière demandé par `workflow_dispatch`. La clé SSH de la CI est restreinte côté serveur par `deploy/deploy-gate.sh` (commandes `deploy`, `rollback` et `reset` seulement) ; le détail est dans [vps-preprod.md](vps-preprod.md#8-clé-ssh-de-la-ci-déploiement-restreint).

## Actions épinglées et Dependabot

- Chaque action est épinglée sur un SHA de commit complet, avec le tag lisible en commentaire (ex. `actions/checkout@3d3c42e5… # v7.0.1`). Une mise à jour change donc le SHA, pas seulement le tag.
- `.github/dependabot.yml`, mises à jour **hebdomadaires**, le lundi à 06:00 (Europe/Brussels) :
  - `composer` : 5 pull requests ouvertes au maximum, label `dependencies`. Groupes : `symfony` (`symfony/*`, mineures et correctifs), `dev-tools` (`phpstan/*`, `friendsofphp/*`, `phpunit/*`, `zenstruck/*`, mineures et correctifs), `autres-correctifs` (correctifs seulement). Les versions majeures de `symfony/*` sont **ignorées** (LTS 7.4). Les majeures des autres paquets arrivent en pull requests individuelles.
  - `github-actions` : un groupe unique `actions` (label `dependencies`, `ci`).
  - `docker` (répertoire `/docker/php`, donc `docker/php/Dockerfile`) : les versions majeures et mineures de `php` sont **ignorées** ; le passage à une nouvelle version de PHP se décide à la main.
- Limites connues :
  - l'image du service `mariadb:11.4` (dans `ci.yml`) est épinglée par empreinte, mais **pas suivie par Dependabot** (cette entrée ne couvre que les `uses:` des actions) : son empreinte se renouvelle à la main, en modifiant `ci.yml` ;
  - `compose.yaml` et `compose.prod.yaml` ne sont pas couverts par l'entrée `docker` (seul `docker/php` l'est). Les images de dev sont épinglées par version seulement (`axllent/mailpit:v1.34.1`, `nginx:1.27-alpine`, `phpmyadmin:5`, `mariadb:11.4`), sans empreinte. Les images de préproduction n'ajoutent rien d'autre que `mariadb`, épinglée par empreinte.

## Reproduire une étape en local

Prérequis : la stack démarrée avec `docker compose up -d --build` (l'image doit être reconstruite pour disposer de pcov) et `vendor/` installé. Toutes les commandes passent par le conteneur `php` avec `-u app`.

Qualité (job `qualite`) :

```bash
docker compose exec -u app php composer validate --strict --no-check-publish
docker compose exec -u app php composer audit --locked
docker compose exec -u app php php bin/console importmap:audit
docker compose exec -u app php php bin/console lint:container
docker compose exec -u app php php bin/console lint:twig templates/
docker compose exec -u app php php bin/console lint:yaml config/
docker compose exec -u app php php bin/console doctrine:schema:validate --skip-sync
docker compose exec -u app -e APP_ENV=test php php bin/console cache:warmup   # avant PHPStan
docker compose exec -u app php composer phpstan
docker compose exec -u app php composer cs-check
```

Correction du style : `docker compose exec -u app php composer cs-fix`, puis relancer `cs-check`.

Tests (job `tests`), avec la base `app_test` en place (voir [docker-setup.md](docker-setup.md#base-de-test-app_test)) :

```bash
docker compose exec -u app php php bin/console doctrine:migrations:migrate -n --env=test
docker compose exec -u app php php bin/console doctrine:schema:validate --env=test
docker compose exec -u app php composer coverage          # PHPUnit avec couverture (pcov activé pour cette commande)
docker compose exec -u app php php bin/phpunit            # suite sans couverture
```

En local, `composer coverage` affiche le rapport texte sur la sortie standard et écrit `var/coverage/clover.xml`. Ne pas lancer deux suites PHPUnit en parallèle : elles partagent `app_test`. Ce risque n'existe pas dans la CI, où chaque job dispose de sa propre base.

## En cas d'échec

1. Ouvrir l'exécution dans l'onglet « Actions », ou en ligne de commande : `gh run list --workflow=ci.yml --limit 5`, puis `gh run view <id> --log-failed`.
2. Repérer le job et l'étape en échec. Les erreurs PHPStan apparaissent directement sur les lignes de la pull request.
3. Relancer la commande correspondante en local (section précédente).
4. Si l'échec vient de l'infrastructure (réseau, service externe, service MariaDB qui ne répond pas), relancer seulement les jobs en échec : bouton « Re-run failed jobs » ou `gh run rerun <id> --failed`.

| Symptôme | Cause fréquente | Action |
| --- | --- | --- |
| `cs-check` échoue | Code non formaté | `composer cs-fix`, puis commit |
| PHPStan échoue sur un code correct | Cache de test non réchauffé en local | `APP_ENV=test php bin/console cache:warmup`, relancer |
| `composer audit` échoue | Alerte sur une dépendance | Mettre à jour le paquet. Si c'est impossible, ajouter `audit.ignore` commenté et daté (ADR 0005) |
| `importmap:audit` échoue | Alerte sur un paquet JavaScript (échec immédiat) | Mettre à jour le paquet (`php bin/console importmap:update`) |
| `importmap:audit` en avertissement seul | API GitHub indisponible ou limitée après 4 tentatives (l'étape passe) | Relancer le workflow plus tard (`gh run rerun <id> --failed`) ; ce n'est pas une vulnérabilité |
| `schema:validate` échoue | Mapping modifié sans migration | `make:migration`, puis `doctrine:migrations:migrate -n`. Jamais `doctrine:schema:update --force` |
| `tests` : base absente ou tables déjà présentes (en local) | Volume de dev mal initialisé | Voir la section « Base de test `app_test` » de [docker-setup.md](docker-setup.md#base-de-test-app_test) |
| Service MariaDB non prêt, délai dépassé | Démarrage lent du runner | Relancer le job |
| Couverture en baisse | Informatif, sans seuil | Aucune action bloquante |

## Suite

- Déploiement sur le VPS, secrets, premier lancement, retour arrière : [vps-preprod.md](vps-preprod.md).
- Reste à faire : valider les workflows avec `actionlint` (jamais exécuté à ce jour) ; renouveler à la main l'empreinte de l'image `mariadb` (hors Dependabot).
