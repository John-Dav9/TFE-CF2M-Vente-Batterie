# Stack Docker de développement

[Retour à l'accueil](../../README.md) · [Vue d'ensemble](../architecture/overview.md) · [Schéma BDD](../architecture/database-schema.md) · [Intégration continue](github-actions.md)

En développement, toutes les briques tournent dans des conteneurs orchestrés par `compose.yaml`. Le serveur HTTP (`nginx`) et le runtime PHP (`php`, php-fpm) sont séparés. **Toutes les commandes Symfony, Composer et PHPUnit s'exécutent dans le conteneur `php`, avec `-u app`.**

> Ce document couvre le mode dev (`compose.yaml`) et l'image PHP multi-cibles. Le déploiement de préproduction (`compose.prod.yaml`, nginx de l'hôte, images `prod`, `nginx-prod` et `seeder`) est décrit dans [vps-preprod.md](vps-preprod.md) et par l'ADR 0005.

## Services

Source : `compose.yaml` (vérifié avec `docker compose config`).

| Service | Image | Ports (hôte, liés à `127.0.0.1`) | Volumes | Dépendances | Rôle |
| --- | --- | --- | --- | --- | --- |
| `nginx` | `nginx:1.27-alpine` | `8000:80` | `.` → `/var/www/html` (ro), `docker/nginx/default.conf`, `app-locations.conf`, `security-headers.conf` (ro) | `php` | Sert `public/`, les fichiers statiques et les uploads ; transmet les `.php` autorisés à php-fpm |
| `php` | build `docker/php/Dockerfile`, cible `dev` (base `php:8.5-fpm`) | aucun (`9000` interne) | `.` → `/var/www/html` (rw) | `database` (healthy) | php-fpm, Composer, console Symfony. `DATABASE_URL` composée à partir de `MARIADB_*` |
| `worker` | même build que `php` (`extends`) | aucun | idem `php` | idem `php` | Consommateur Messenger et Scheduler, **profil `worker`** (non démarré par défaut) |
| `database` | `mariadb:11.4` | `3306:3306` | volume `database_data` → `/var/lib/mysql` ; `docker/database/init` → `/docker-entrypoint-initdb.d` (ro) | aucune | MariaDB, base `app` et base `app_test` (healthcheck `healthcheck.sh --connect --innodb_initialized`) |
| `phpmyadmin` | `phpmyadmin:5` | `8080:80` | aucun | `database` (healthy) | Interface d'administration de la base (`PMA_HOST=database`, `UPLOAD_LIMIT=64M`) |
| `mailer` | `axllent/mailpit:v1.34.1` | `8025:8025` (interface), `1025:1025` (SMTP) | aucun | aucune | Capture des emails (`MAILER_DSN=smtp://mailer:1025`) |

Points à connaître :
- Tous les ports publiés sont liés à `127.0.0.1` : rien n'est joignable depuis le réseau local. Les services internes (`php:9000`, `database` côté Docker) ne sont pas publiés.
- nginx transmet les `.php` à `php:9000` (`fastcgi_pass`) ; tout autre script PHP renvoie 404.
- `DATABASE_URL` est composée dans `compose.yaml` à partir de `MARIADB_USER`, `MARIADB_PASSWORD` et `MARIADB_DATABASE`. Une variable d'environnement réelle prime sur `.env` (où `DATABASE_URL` reste fixée à `app_dev_password`).
- Le mot de passe est injecté tel quel dans l'URL : utiliser des caractères sûrs (lettres, chiffres, `_`, `-`) ou le pré-encoder en pourcentage (ex. `@` → `%40`, `/` → `%2F`, `#` → `%23`).
- MariaDB n'applique `MARIADB_USER` et `MARIADB_PASSWORD` qu'à la **première** initialisation du volume. Changer ces variables ensuite ne modifie pas le compte existant : soit rétablir l'ancien mot de passe, soit supprimer le volume (`docker compose down -v`, perte des données).
- Le volume `database_data` est nommé `tfe-cf2m-vente-batterie_database_data` : `docker compose down -v` le supprime (perte des données).
- Les images `nginx`, `phpmyadmin` et `mariadb` ne sont pas épinglées par empreinte en dev (contrairement à la CI pour MariaDB, voir [github-actions.md](github-actions.md)).

### Image PHP : cibles de `docker/php/Dockerfile`

Le même Dockerfile sert à la dev et à la préproduction. Compose choisit la cible `dev` (`target: dev` dans `compose.yaml`), qui est aussi la cible construite par défaut (`docker build` sans `--target`) : elle est donc placée en dernier dans le fichier.

| Cible | Contenu | Utilisée par |
| --- | --- | --- |
| `base` | `php:8.5-fpm`, extensions `intl`, `pdo_mysql`, `zip`, `gd` (freetype, jpeg, webp), `WORKDIR /var/www/html` | commune à toutes les cibles PHP |
| `code` | sources de l'application (sans `vendor/`) | intermédiaire |
| `composer` | Composer 2 (intermédiaire, jamais déployée) | intermédiaire |
| `vendor` | `composer install --no-dev`, autoload `classmap-authoritative`, `.env.local.php` de prod | intermédiaire |
| `prod` | `base` + code + `vendor`, assets compilés, cache de prod chauffé ; `php.prod.ini` | `php` et `worker` de `compose.prod.yaml` |
| `nginx-prod` | `nginx:1.27-alpine` + `public/` compilé de `prod`, `default.prod.conf` (modèle envsubst), `app-locations.conf`, `security-headers.conf`, `maintenance.html` | `nginx` de `compose.prod.yaml` |
| `vendor-dev` | `composer install` avec les dépendances de dev (Foundry, fixtures) | intermédiaire |
| `seeder` | code + `vendor-dev` + `fixtures/photos/` ; `APP_ENV=dev` au lancement ; `USER www-data` | profil `demo` (remise à zéro de la démo) |
| `dev` | base + Composer, git, `pcov` (désactivé), utilisateur `app` à l'UID/GID de l'hôte | `compose.yaml` (cible par défaut) |

Construire une cible précise (sans toucher à la stack de dev) :

```bash
docker build -f docker/php/Dockerfile --target prod -t drumora-local/php:test .
docker build -f docker/php/Dockerfile --target nginx-prod -t drumora-local/nginx:test .
docker build -f docker/php/Dockerfile --target seeder -t drumora-local/seeder:test .
```

Le contexte de build exclut les fichiers listés dans `.dockerignore` (dépôt git, `docs/`, `deploy/`, `tests/`, `var/`, `vendor/`, dépendances JavaScript, uploads et miniatures, fichiers `.env.*.local`, `compose*.yaml`). Les uploads et les miniatures sont des volumes, jamais copiés dans l'image.

Les images de préproduction sont construites et poussées par le job `image` de la CI (voir [github-actions.md](github-actions.md)). Les commandes `docker compose exec` de dev ne s'appliquent pas à elles : pour exécuter une commande dans l'image de prod, passer par `compose.prod.yaml` (voir [vps-preprod.md](vps-preprod.md)).

### Service `worker` (profil)

`worker` exécute `messenger:consume async scheduler_default --time-limit=3600 --memory-limit=128M`. Il n'est utile que si `MESSENGER_TRANSPORT_DSN` pointe vers un transport asynchrone. En dev et en test, la valeur est `sync://` (`.env.dev`, `.env.test`) : rien à consommer, le service reste inutile.

```bash
docker compose --profile worker up -d worker
docker compose --profile worker logs -f worker
docker compose --profile worker stop worker
```

## Fichiers `docker/`

| Fichier | Contenu |
| --- | --- |
| `docker/php/Dockerfile` | Base `php:8.5-fpm` ; extensions `intl`, `pdo_mysql`, `zip`, `gd` (freetype, jpeg, webp) ; extension `pcov` (chargée, désactivée par défaut) ; Composer copié depuis `composer:2` ; utilisateur `app` d'UID/GID `${UID}`/`${GID}` (1000 par défaut) ; pool `www` exécuté en `app` |
| `docker/php/php.ini` | Copié en `zz-dev.ini` : `memory_limit=512M`, `upload_max_filesize=10M`, `post_max_size=12M`, `date.timezone=Europe/Brussels`, opcache avec `validate_timestamps=1`, `pcov.enabled=0`, `pcov.directory=/var/www/html/src` |
| `docker/nginx/default.conf` | Configuration **de dev** : `root /var/www/html/public`, `client_max_body_size 12M`, `server_tokens off`, `location ^~ /assets/` (AssetMapper servi par Symfony), inclusion de `app-locations.conf`. `map` `$vary_accept` pour `Vary: Accept` |
| `docker/nginx/app-locations.conf` | Blocs **communs** (dev et prod), inclus dans le `server` : fallback `try_files` vers `index.php` ; miniatures `/media/cache/(product_thumb\|product_detail)/…` servies si le fichier existe, sinon passées à Symfony ; `/media/cache/resolve/…` relancé vers `index.php` par `rewrite ^ /index.php last;` ; tout autre `/media/cache/` → 404 ; fichiers statiques (`expires 7d`) ; bloc `/index.php` (`fastcgi_pass php:9000`, `Vary` sur la redirection de miniature, en-têtes de sécurité refaits) ; autres `.php` → 404 |
| `docker/nginx/default.prod.conf` | **Modèle** de préproduction (envsubst, voir ci-dessous), utilisé par la cible `nginx-prod` |
| `docker/nginx/maintenance.html` | Page de maintenance (503) servie pendant un déploiement ou une remise à zéro |
| `docker/php/php.prod.ini` | Réglages PHP de prod (`display_errors` off, OPcache sans revalidation, préchargement `config/preload.php`) ; copié en `zz-prod.ini` dans les cibles `prod` et `seeder` |
| `deploy/host-nginx/drumora.conf.example` | Modèle du nginx de l'hôte (TLS Certbot, HSTS, `proxy_pass` vers `127.0.0.1:4005` et `4006`) ; non appliqué par le déploiement (voir [vps-preprod.md](vps-preprod.md)) |
| `compose.prod.yaml` | Stack de préproduction (nginx, php, worker, database, mailpit, seeder ; ports `127.0.0.1:4005` et `127.0.0.1:4006` seulement), distincte de `compose.yaml` |
| `docker/nginx/security-headers.conf` | En-têtes `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` (inclus dans `server`) |
| `docker/database/init/01-test-db.sql` | Crée la base `app_test` et accorde `ALL` sur `app_test.*` à `app` (voir ci-dessous) |

### Pourquoi `rewrite ... last` sur `/media/cache/resolve/`

`try_files $uri /index.php …` sur cette route servirait `index.php` en statique. Le `rewrite ^ /index.php last;` relance la recherche de location, qui envoie la requête à php-fpm ; `REQUEST_URI` reste l'URL d'origine. Le `Vary: Accept` est posé dans le bloc `index.php`, car la redirection dépend de l'en-tête `Accept` (WebP ou non) : un cache partagé placé devant doit en tenir compte.

### Modèle de production `default.prod.conf`

Utilisé par la cible `nginx-prod` (copié en `/etc/nginx/templates/default.conf.template`) : l'image nginx remplace les **variables d'environnement définies** (envsubst) et laisse intactes les variables nginx (`$uri`…). `/healthz` répond `ok` sans PHP (sonde de santé du conteneur).

| Variable | Rôle |
| --- | --- |
| `NGINX_SERVER_NAME` | Nom de domaine du site (`server_name`) |
| `PROXY_SUBNET` | Sous-réseau Docker du projet (`EDGE_SUBNET`) : sa passerelle est l'adresse du nginx de l'hôte, seule autorisée à fournir `X-Forwarded-For` (`set_real_ip_from`) |

Contenu, par rapport à la dev :
- `realip` : `real_ip_header X-Forwarded-For`, `real_ip_recursive off`. PHP reçoit l'adresse de la passerelle Docker dans `REMOTE_ADDR` et lit lui-même `X-Forwarded-For` (`trusted_proxies`).
- Limiteurs `limit_req` (réponse 429, journal en `warn`) :

| Zone | Débit | Burst | Clé (cible) |
| --- | --- | --- | --- |
| `live` | 10 r/s | 20 | `/_components/` |
| `sensible` | 2 r/s | 10 | `/commande`, `/paiement`, `/connexion`, `/inscription`, `/mot-de-passe-oublie`, `/verification-email` |
| `media` | 5 r/s | 20 | `/media/cache/resolve/` |
| `admin` | 1 r/s | 30 | `POST /admin…` seulement |

- `/uploads/` → 404 : les originaux ne sont jamais servis (seul Liip les lit sur disque).
- `/assets/` : fichiers compilés (`asset-map:compile`, noms à empreinte), `Cache-Control: public, max-age=31536000, immutable`, pas de PHP.
- Maintenance : si le fichier `/maintenance/on` existe, nginx répond 503 avec `maintenance.html` (`Retry-After: 300`, `Cache-Control: no-store`), sans atteindre PHP ni la base.

## Démarrage

```bash
# Depuis la racine du dépôt (WSL : travailler dans le système de fichiers Linux, pas dans /mnt/c)
docker compose up -d --build
docker compose ps                                  # nginx, php, database, phpmyadmin, mailer « running », database « healthy »

# Dépendances PHP (si vendor/ est absent)
docker compose exec -u app php composer install

# Schéma et données de démo
docker compose exec -u app php php bin/console doctrine:migrations:migrate -n
docker compose exec -u app php php bin/console doctrine:fixtures:load -n
```

Le premier démarrage peut prendre une trentaine de secondes : `php` attend que MariaDB soit `healthy`.

`APP_SECRET` est vide dans `.env` ; il doit être renseigné dans `.env.local` (fichier non versionné, déjà ignoré par `.gitignore`).

### Adresses

| Outil | URL | Identifiants |
| --- | --- | --- |
| Site (via nginx) | http://localhost:8000 | voir comptes de démo ci-dessous |
| phpMyAdmin | http://localhost:8080 | `app` / `app_dev_password` (factices, `compose.yaml`) ; `root` / `root_dev_password` |
| Mailpit | http://localhost:8025 | aucun |
| SMTP Mailpit (depuis l'hôte) | `127.0.0.1:1025` | aucun |
| MariaDB (depuis l'hôte, client SQL) | `127.0.0.1:3306` | `app` / `app_dev_password` |

### Accès depuis Windows (WSL2)

Le dépôt tourne dans WSL. Les ports sont liés à `127.0.0.1` de la distribution : depuis Windows, le transfert `localhost` de WSL2 relaie ces ports, et `http://localhost:8000` (et les autres adresses ci-dessus) doit répondre. Ne pas chercher à joindre l'adresse IP de WSL : elle n'est pas publiée.

Si l'adresse ne répond pas depuis Windows : vérifier d'abord `docker compose ps` dans WSL, puis redémarrer la stack. Ce comportement n'est pas vérifié sur tous les postes ; il dépend de la configuration réseau de WSL2.

## Commandes courantes

Toujours passer `-u app` :

```bash
docker compose exec -u app php php bin/console debug:router
docker compose exec -u app php php bin/console workflow:dump order_process   # graphe DOT
docker compose exec -u app php php bin/console debug:config framework workflows
docker compose exec -u app php php bin/console lint:container
docker compose exec -u app php php bin/console lint:twig templates/
docker compose exec -u app php php bin/console lint:yaml config/
docker compose exec -u app php php bin/console make:migration
docker compose exec -u app php php bin/console doctrine:migrations:status
docker compose exec -u app php php bin/console doctrine:migrations:migrate -n
docker compose exec -u app php composer require <paquet>
docker compose exec -u app php php bin/phpunit                    # suite complète
docker compose exec -u app php php bin/phpunit tests/Unit/Cart/CartTest.php
docker compose exec -u app php composer coverage                  # suite complète avec couverture (pcov)
docker compose exec -u app php composer phpstan                   # analyse statique (niveau 8)
docker compose exec -u app php composer cs-check                  # style (PHP-CS-Fixer, sans modification)
docker compose exec -u app php composer cs-fix                    # correction du style
docker compose exec -u app php sh                                 # shell dans le conteneur
docker compose logs -f nginx php                                  # journaux
docker compose --profile worker up -d worker                      # consommateur Messenger (facultatif)
```

`composer phpstan` lit le conteneur de test : lancer d'abord `docker compose exec -u app -e APP_ENV=test php php bin/console cache:warmup` si le cache est absent ou obsolète. Les mêmes commandes sont rejouées par la CI (voir [github-actions.md](github-actions.md)).

## pcov (couverture de code)

- L'extension `pcov` est installée dans l'image de dev mais **désactivée par défaut** (`pcov.enabled = 0` dans `zz-dev.ini`) : le PHP courant ne paie aucun surcoût.
- `composer coverage` active pcov pour cette seule commande (`-d pcov.enabled=1`) et lance PHPUnit avec un rapport texte et un `var/coverage/clover.xml`.
- Seul `src/` est mesuré (`pcov.directory`).
- Après une modification de `docker/php/Dockerfile`, reconstruire l'image : `docker compose up -d --build`.

```bash
docker compose exec -u app php composer coverage
```

**Pourquoi `-u app`.** Sans cette option, `docker compose exec` s'exécute en `root`. Les fichiers créés dans les dossiers montés (`var/`, `public/media/`, `vendor/`…) appartiennent alors à `root` sur l'hôte, et les commandes suivantes ne peuvent plus les modifier. L'utilisateur `app` a l'UID/GID de l'hôte.

Ne pas lancer deux suites PHPUnit en parallèle : elles partagent la base `app_test`.

## Base de test `app_test`

Doctrine ajoute le suffixe `_test` à la base `app` en environnement `test` (`dbname_suffix` dans `config/packages/doctrine.yaml`). La base `app_test` doit donc exister, avec les droits de `app`.

`docker/database/init/01-test-db.sql` la crée et accorde `ALL PRIVILEGES` sur `app_test.*` uniquement. MariaDB n'exécute ce script qu'**au premier démarrage d'un volume vide**.

Sur un volume déjà initialisé, appliquer le script à la main (le mot de passe root est lu dans le conteneur, il n'apparaît pas dans la commande) :

```bash
docker compose exec -T database sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD"' < docker/database/init/01-test-db.sql
```

> Cette commande n'a pas encore été exécutée sur un volume existant : à valider au premier usage.

Si la base de test est corrompue (« Unknown database », « Table already exists ») :

```bash
docker compose exec -u app php php bin/console doctrine:database:drop --force --if-exists --env=test
docker compose exec -u app php php bin/console doctrine:database:create --env=test
docker compose exec -u app php php bin/console doctrine:migrations:migrate -n --env=test
```

## Données de démo

`doctrine:fixtures:load -n` appelle `App\DataFixtures\AppFixtures`, qui charge `App\Story\AppStory` (catalogue, utilisateurs, commandes). **Le chargement purge la base `app`.**

| Compte | Rôle | Mot de passe |
| --- | --- | --- |
| `admin@demo.test` | `ROLE_ADMIN` (back-office `/admin`) | `demo1234` |
| `claire@demo.test`, `thomas@demo.test`, `amina@demo.test` | client | `demo1234` |

- Les images de produits sont des photos versionnées dans `fixtures/photos/` (générées pour la démo, sans marque). `DemoPhotoImporter` les copie réencodées dans `public/uploads/products/` (nom `<slug>-<8 hex>.jpg`) ; à défaut de photo, une image GD est générée.
- Les commandes de démo passent par le workflow (2 `pending_payment`, 2 `paid`, 1 `shipped`, 1 `cancelled`, 1 `refunded`) ; leurs emails arrivent dans Mailpit.
- La purge des tables est faite avec les vérifications de clés étrangères suspendues (`App\DataFixtures\ForeignKeyChecksPurgerFactory`), à cause de la clé auto-référencée `category.parent_id`. `--purge-with-truncate` ne fonctionne pas.
- Ces identifiants sont factices. Ne jamais charger les fixtures en production (point ouvert de préproduction).

## Emails et paiement factice

- En dev et en test, Messenger utilise `MESSENGER_TRANSPORT_DSN=sync://` (`.env.dev`, `.env.test`) : les emails partent immédiatement vers Mailpit, sans worker.
- Le paiement factice ne passe par aucun service externe : `/paiement/simulation/{id}` propose succès, échec et abandon (voir [vue d'ensemble](../architecture/overview.md#parcours-client)).

## Dépannage

| Symptôme | Cause et solution |
| --- | --- |
| Fichiers appartenant à `root` dans le dépôt | Commande lancée sans `-u app`. Relancer avec `-u app` ; corriger les droits si nécessaire (`sudo chown -R $USER: var public/media`). |
| Fichiers créés par php-fpm en `0666` | Le pool php-fpm n'applique pas l'umask (`process.umask` refusé, `auto_prepend_file` sans effet) ; Liip force ses dossiers en `0777`. Risque faible en dev (fichiers ignorés par git). Piste : entrypoint lançant php-fpm après `umask 0022` (agent `devops`). |
| `Unknown database 'app_test'` ou tables déjà présentes | Voir « Base de test `app_test` » ci-dessus. |
| Connexion à la base refusée après avoir changé `MARIADB_PASSWORD` | Le compte du volume garde l'ancien mot de passe (initialisation unique, voir « Points à connaître »). Rétablir l'ancienne valeur, ou supprimer le volume. Vérifier aussi que le mot de passe est URL-safe. |
| Ports déjà utilisés (`8000`, `8080`, `8025`, `1025`, `3306`) | Arrêter le service occupant le port, ou modifier le mapping dans `compose.yaml`. |
| Site inaccessible depuis Windows | Voir « Accès depuis Windows (WSL2) ». |
| Email non visible | Vérifier que `mailer` est `running` et consulter http://localhost:8025. |
| Miniatures non générées | Le driver est `gd` (WebP natif). `imagick` n'est pas installé. Les miniatures sont écrites dans `public/media/cache/` et servies par nginx au second appel. |
| `/media/cache/…` renvoie 404 | Normal pour tout chemin qui n'est pas une miniature `product_thumb` / `product_detail` ou une route `resolve` (liste blanche de `app-locations.conf`). |
| Avertissements de dépréciation LiipImagine 2.19 (`FilterExtension`, `FilterTrait`) | Connus, non bloquants ; à surveiller à la mise à jour. |

## Voir aussi

- [Vue d'ensemble de l'architecture](../architecture/overview.md)
- [Schéma de la base de données](../architecture/database-schema.md)
- [Intégration continue](github-actions.md)
- Décisions : [ADR 0001](../architecture/decisions/0001-modele-de-donnees.md), [0002](../architecture/decisions/0002-panier.md), [0003](../architecture/decisions/0003-commande-workflow.md), [0004](../architecture/decisions/0004-back-office.md), [0005](../architecture/decisions/0005-preproduction.md)
