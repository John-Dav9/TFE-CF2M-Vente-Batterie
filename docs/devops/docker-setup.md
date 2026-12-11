# Stack Docker de développement

[Retour à l'accueil](../../README.md) · [Vue d'ensemble](../architecture/overview.md) · [Schéma BDD](../architecture/database-schema.md) · [Intégration continue](github-actions.md)

En développement, toutes les briques tournent dans des conteneurs orchestrés par `compose.yaml`. Le serveur HTTP (`nginx`) et le runtime PHP (`php`, php-fpm) sont séparés. **Toutes les commandes Symfony, Composer et PHPUnit s'exécutent dans le conteneur `php`.**

> Le déploiement de préproduction est décrit à part (étape 13, `docs/devops/vps-preprod.md`, non encore rédigé). Ce document ne couvre que le mode dev.

## Services

Source : `compose.yaml` (vérifié avec `docker compose config`).

| Service | Image | Ports (hôte) | Volumes | Dépendances | Rôle |
| --- | --- | --- | --- | --- | --- |
| `nginx` | `nginx:1.27-alpine` | `8000:80` | `.` → `/var/www/html` (ro), `docker/nginx/default.conf`, `docker/nginx/security-headers.conf` | `php` | Sert `public/`, les fichiers statiques et les uploads ; transmet les `.php` autorisés à php-fpm |
| `php` | build `docker/php/Dockerfile` (base `php:8.5-fpm`) | aucun (`9000` interne) | `.` → `/var/www/html` (rw) | `database` (healthy) | php-fpm, Composer, console Symfony |
| `database` | `mariadb:11.4` | `3306:3306` | volume `database_data` → `/var/lib/mysql` ; `docker/database/init` → `/docker-entrypoint-initdb.d` (ro) | aucune | MariaDB, base `app` et base `app_test` |
| `phpmyadmin` | `phpmyadmin:5` | `8080:80` | aucun | `database` (healthy) | Interface d'administration de la base (`PMA_HOST=database`, `UPLOAD_LIMIT=64M`) |
| `mailer` | `axllent/mailpit:latest` | `8025:8025` (interface), `1025:1025` (SMTP) | aucun | aucune | Capture des emails (`MAILER_DSN=smtp://mailer:1025`) |

Points à connaître :
- nginx transmet les `.php` à `php:9000` (`fastcgi_pass`) ; tout autre script PHP renvoie 404.
- Le volume `database_data` est nommé `tfe-cf2m-vente-batterie_database_data` : `docker compose down -v` le supprime (perte des données).
- L'image `mailer` n'est pas épinglée (`latest`) : à figer sur une version précise (point ouvert, reproductibilité CI).
- Le port MariaDB (`3306`) est publié sur toutes les interfaces de l'hôte. Sur un réseau partagé, le lier à `127.0.0.1` (point ouvert de préproduction).

## Fichiers `docker/`

| Fichier | Contenu |
| --- | --- |
| `docker/php/Dockerfile` | Base `php:8.5-fpm` ; extensions `intl`, `pdo_mysql`, `zip`, `gd` (freetype, jpeg, webp) ; extension `pcov` (chargée, désactivée par défaut) ; Composer copié depuis `composer:2` ; utilisateur `app` d'UID/GID `${UID}`/`${GID}` (1000 par défaut) ; pool `www` exécuté en `app` |
| `docker/php/php.ini` | Copié en `zz-dev.ini` : `memory_limit=512M`, `upload_max_filesize=10M`, `post_max_size=12M`, `date.timezone=Europe/Brussels`, opcache avec `validate_timestamps=1`, `pcov.enabled=0`, `pcov.directory=/var/www/html/src` |
| `docker/nginx/default.conf` | `root /var/www/html/public` ; `try_files` vers `index.php` ; `location ^~ /media/cache/` (miniatures LiipImagine) et `^~ /assets/` (AssetMapper en dev) passés à Symfony ; fichiers statiques servis directement (`expires 7d`) ; `client_max_body_size 12M` |
| `docker/nginx/security-headers.conf` | En-têtes `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` (inclus dans `server`) |
| `docker/database/init/01-test-db.sql` | Crée la base `app_test` et accorde `ALL` sur `app_test.*` à `app` (voir ci-dessous) |

## Démarrage

```bash
# Depuis la racine du dépôt (WSL : travailler dans le système de fichiers Linux, pas dans /mnt/c)
docker compose up -d --build
docker compose ps                                  # tous les services « running », database « healthy »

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

- Les images de produits sont générées avec GD au chargement, dans `public/uploads/products/` : aucune image téléchargée ni versionnée.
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
| Connexion à la base impossible après avoir changé `MARIADB_PASSWORD` dans le shell | `DATABASE_URL` est fixé dans `.env` (`app_dev_password`) et ne suit pas les variables `MARIADB_*`. Définir `DATABASE_URL` dans `.env.local`, avec le même mot de passe. |
| Ports déjà utilisés (`8000`, `8080`, `8025`, `1025`, `3306`) | Arrêter le service occupant le port, ou modifier le mapping dans `compose.yaml`. |
| Email non visible | Vérifier que `mailer` est `running` et consulter http://localhost:8025. |
| Miniatures non générées | Le driver est `gd` (WebP natif). `imagick` n'est pas installé. Les miniatures sont écrites dans `public/media/cache/` et servies par nginx au second appel. |
| Avertissements de dépréciation LiipImagine 2.19 (`FilterExtension`, `FilterTrait`) | Connus, non bloquants ; à surveiller à la mise à jour. |

## Voir aussi

- [Vue d'ensemble de l'architecture](../architecture/overview.md)
- [Schéma de la base de données](../architecture/database-schema.md)
- Décisions : [ADR 0001](../architecture/decisions/0001-modele-de-donnees.md), [0002](../architecture/decisions/0002-panier.md), [0003](../architecture/decisions/0003-commande-workflow.md), [0004](../architecture/decisions/0004-back-office.md)
