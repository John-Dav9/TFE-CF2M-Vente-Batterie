# syntax=docker/dockerfile:1
# Image PHP multi-stage (ADR 0005, décision 3).
#
#   base        php-fpm + extensions (commune)
#   dev         + Composer, git, pcov, utilisateur à l'UID de l'hôte   -> compose.yaml (cible par défaut)
#   code        code de l'application (sans vendor)
#   vendor      composer install --no-dev, autoload optimisé, .env.local.php de prod
#   prod        base + code + vendor, assets compilés, cache chauffé    -> php et worker
#   nginx-prod  nginx + public/ compilé de `prod`                       -> nginx
#   vendor-dev  composer install avec les dépendances de dev (fixtures)
#   seeder      code + vendor-dev + photos de démo                      -> remise à zéro de la démo
#
# `dev` doit rester la cible par défaut de compose.yaml (`docker compose build` sans `target`).
# La dernière cible du fichier est celle construite sans `--target` : on y replace donc `dev`.

############################################################
# base : commune à toutes les cibles PHP
############################################################
FROM php:8.5-fpm AS base
# opcache est intégré au cœur de PHP 8.5 : pas d'extension à installer

# Les paquets -dev (en-têtes) restent dans l'image : plus simple et fiable que de
# rechercher les bibliothèques d'exécution une à une.
RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libicu-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev libwebp-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql zip gd \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

############################################################
# code : sources de l'application (pas de vendor, pas de secrets)
############################################################
FROM base AS code
COPY bin/ bin/
COPY config/ config/
COPY migrations/ migrations/
COPY public/ public/
COPY src/ src/
COPY templates/ templates/
COPY translations/ translations/
COPY assets/ assets/
COPY importmap.php composer.json composer.lock symfony.lock .env .env.dev ./

############################################################
# composer : Composer + git/unzip (cible intermédiaire, jamais déployée)
############################################################
FROM base AS composer
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1 \
    COMPOSER_MEMORY_LIMIT=-1

############################################################
# vendor : dépendances de production uniquement
############################################################
FROM composer AS vendor
COPY composer.json composer.lock symfony.lock ./
RUN --mount=type=cache,target=/root/.cache/composer \
    composer install --no-dev --no-scripts --no-autoloader --prefer-dist
COPY --from=code /var/www/html/ ./
# Autoload en classmap autoritaire ; variables non secrètes de .env figées dans .env.local.php
# (les variables d'environnement réelles du serveur restent prioritaires).
RUN composer dump-autoload --no-dev --classmap-authoritative --no-scripts \
    && composer dump-env prod

############################################################
# prod : image servie (php-fpm et worker Messenger)
############################################################
FROM base AS prod
COPY docker/php/php.prod.ini /usr/local/etc/php/conf.d/zz-prod.ini
COPY --from=vendor /var/www/html/ ./

# Aucune valeur secrète ici : variables factices uniquement pour le chauffage du cache
# (les %env()% sont résolues à l'exécution). Passées en préfixe de commande, non persistées dans l'image.
RUN set -eux; \
    export APP_ENV=prod APP_DEBUG=0 APP_SECRET=build-only \
        DATABASE_URL='mysql://build:build@localhost:3306/build?serverVersion=11.4.0-MariaDB&charset=utf8mb4' \
        MAILER_DSN='null://null' DEMO_MAILER_DSN='null://null' MAILER_FROM='build@example.invalid'; \
    mkdir -p var/cache var/log public/uploads/products public/media/cache; \
    php bin/console importmap:install; \
    php bin/console asset-map:compile; \
    php bin/console assets:install public; \
    php bin/console cache:warmup; \
    chown -R www-data:www-data var public/uploads public/media; \
    chown root:root /var/www/html; chmod 755 /var/www/html

# Code en lecture seule pour www-data ; seuls var/ et les volumes d'images sont inscriptibles.
# php-fpm (maître root dans le conteneur) lance ses workers en www-data (pool par défaut) ;
# le worker Messenger est lancé en www-data par compose (`user:`).
EXPOSE 9000
CMD ["php-fpm"]

############################################################
# nginx-prod : nginx + fichiers publics compilés de l'image php
############################################################
FROM nginx:1.27-alpine AS nginx-prod
COPY docker/nginx/app-locations.conf /etc/nginx/app-locations.conf
COPY docker/nginx/security-headers.conf /etc/nginx/security-headers.conf
# Modèle traité par envsubst au démarrage (NGINX_SERVER_NAME, PROXY_SUBNET)
COPY docker/nginx/default.prod.conf /etc/nginx/templates/default.conf.template
COPY docker/nginx/maintenance.html /usr/share/nginx/maintenance/maintenance.html
COPY --from=prod /var/www/html/public/ /var/www/html/public/
# Les points de montage des volumes existent mais sont vides dans cette image
RUN rm -rf /var/www/html/public/uploads /var/www/html/public/media \
    && mkdir -p /var/www/html/public/media/cache /maintenance

############################################################
# vendor-dev : dépendances de dev (fixtures, Foundry)
############################################################
FROM composer AS vendor-dev
COPY composer.json composer.lock symfony.lock ./
RUN --mount=type=cache,target=/root/.cache/composer \
    composer install --no-scripts --no-autoloader --prefer-dist
COPY --from=code /var/www/html/ ./
RUN composer dump-autoload --classmap-authoritative --no-scripts

############################################################
# seeder : recharge la démo (profil « demo », jamais démarré en continu)
############################################################
FROM base AS seeder
COPY docker/php/php.prod.ini /usr/local/etc/php/conf.d/zz-prod.ini
COPY --from=vendor-dev /var/www/html/ ./
COPY fixtures/photos/ fixtures/photos/
# Lancé avec APP_ENV=dev, APP_DEBUG=0 (bundles de fixtures actifs). Cache pré-chauffé avec des
# variables factices ; les volumes d'images appartiennent à www-data.
RUN set -eux; \
    export APP_ENV=dev APP_DEBUG=0 APP_SECRET=build-only \
        DATABASE_URL='mysql://build:build@localhost:3306/build?serverVersion=11.4.0-MariaDB&charset=utf8mb4' \
        MAILER_DSN='null://null' DEMO_MAILER_DSN='null://null' MAILER_FROM='build@example.invalid'; \
    mkdir -p var/cache var/log public/uploads/products public/media/cache; \
    php bin/console cache:warmup; \
    chown -R www-data:www-data var public/uploads public/media; \
    chown root:root /var/www/html; chmod 755 /var/www/html
USER www-data
CMD ["php", "bin/console", "doctrine:fixtures:load", "--no-interaction"]

############################################################
# dev : image de développement (cible PAR DÉFAUT, placée en dernier)
############################################################
FROM base AS dev

ARG UID=1000
ARG GID=1000

# pcov : mesure de couverture (plus léger que Xdebug). Chargé mais désactivé par défaut
# (pcov.enabled=0 dans zz-dev.ini) : activé à la demande, voir `composer coverage`.
RUN pecl install pcov && docker-php-ext-enable pcov

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-dev.ini

# php-fpm tourne avec l'UID/GID de l'hôte (droits du bind mount)
RUN groupadd -o -g "${GID}" app && useradd -o -m -u "${UID}" -g "${GID}" -s /bin/bash app \
    && printf '[www]\nuser = app\ngroup = app\n' > /usr/local/etc/php-fpm.d/zz-user.conf
