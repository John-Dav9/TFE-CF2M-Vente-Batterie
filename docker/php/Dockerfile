# syntax=docker/dockerfile:1
FROM php:8.5-fpm
# opcache est intégré au cœur de PHP 8.5 : pas d'extension à installer

ARG UID=1000
ARG GID=1000

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libicu-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev libwebp-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql zip gd \
    && rm -rf /var/lib/apt/lists/*

# pcov : mesure de couverture (plus léger que Xdebug). Chargé mais désactivé par défaut
# (pcov.enabled=0 dans zz-dev.ini) : activé à la demande, voir `composer coverage`.
RUN pecl install pcov && docker-php-ext-enable pcov

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-dev.ini

# php-fpm tourne avec l'UID/GID de l'hôte (droits du bind mount)
RUN groupadd -o -g "${GID}" app && useradd -o -m -u "${UID}" -g "${GID}" -s /bin/bash app \
    && printf '[www]\nuser = app\ngroup = app\n' > /usr/local/etc/php-fpm.d/zz-user.conf

WORKDIR /var/www/html
