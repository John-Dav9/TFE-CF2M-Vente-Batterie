# Stack Docker de dev (étape 1)

- **Date** : 2026-12-03 12:20
- **Branche** : Feature/05docker

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, contrôle des fichiers produits, rédaction de la fiche, mise à jour de `MEMORY.md` et `PLAN.md` |
| devops | sonnet | Création de `compose.yaml` et `docker/`, build et démarrage de la stack ; 5 services démarrés |
| verificateur | haiku | Stack saine (config valide, services up, `database` healthy, extensions présentes, `nginx -t` OK) ; lints et tests Symfony non exécutables (pas de squelette) |

**Échecs et reprises** : premier build en échec chez `devops` (`docker-php-ext-install opcache` plante sur PHP 8.5, car opcache y est intégré au cœur) ; corrigé par `devops` lui-même en retirant `opcache` de la liste (opcache reste actif).

## Fichier(s) modifié(s)

- `compose.yaml` — créé
- `docker/php/Dockerfile` — créé
- `docker/php/php.ini` — créé
- `docker/nginx/default.conf` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-03_12-20_Stack-docker-dev.md` — créé

## Résumé des changements

- `compose.yaml` : 5 services.
  - `nginx` (`nginx:1.27-alpine`) : port 8000, code monté en lecture seule.
  - `php` : construit depuis `docker/php/Dockerfile` ; dépend de `database` en `service_healthy`.
  - `database` (`mariadb:11.4`) : volume nommé `database_data`, healthcheck `healthcheck.sh --connect --innodb_initialized`, port 3306.
  - `phpmyadmin` (`phpmyadmin:5`) : port 8080.
  - `mailer` (Mailpit) : interface sur 8025, SMTP sur 1025.
- Identifiants de dev factices en valeurs par défaut dans `compose.yaml` (`${MARIADB_PASSWORD:-app_dev_password}`, etc.), surchargeables depuis le shell. Aucun `.env` n'a été créé, pour éviter un conflit avec celui de Symfony.
- `docker/php/Dockerfile` : `php:8.5-fpm`.
  - Extensions `intl`, `pdo_mysql`, `zip` et `gd` (freetype, jpeg, webp) ; opcache est intégré.
  - `git`, `unzip` et Composer 2.
  - php-fpm tourne avec l'utilisateur `app`, aux UID/GID de l'hôte (args, 1000 par défaut).
- `docker/php/php.ini` : `memory_limit 512M`, `upload_max_filesize 10M`, `post_max_size 12M`, fuseau `Europe/Brussels`.
- `docker/nginx/default.conf` : racine `public/`, front controller `index.php` via fastcgi vers `php:9000`, `client_max_body_size 12M`, fichiers statiques (dont `public/uploads/`) servis directement, autres `.php` en 404.
- `PLAN.md` : cases de l'étape 1 cochées.

## Raison

Étape 1 de `PLAN.md` : disposer de l'environnement d'exécution conforme à CLAUDE.md §2.1 (séparation nginx / php-fpm, aucun Node.js) avant de générer le squelette Symfony.

## Vérification

`verificateur` : **non exécutable** pour les lints et tests Symfony (`bin/console` absent, attendu avant l'étape 2 ; à revérifier dès que le squelette existe). Contrôles de la stack OK :
- `docker compose config -q` ;
- `docker compose ps` (5 services up, `database` healthy) ;
- `php -m` (intl, pdo_mysql, zip, gd, Zend OPcache) ;
- PHP 8.5.13, Composer 2.11.3 ;
- `nginx -t` ;
- HTTP 200 sur 8080 et 8025, 404 sur 8000 (attendu sans `public/index.php`).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Points ouverts » (imagick, épinglage de Mailpit).

## Message de commit proposé

```
feat: stack Docker de dev (nginx, php 8.5-fpm, MariaDB 11.4, phpMyAdmin, Mailpit)
```
