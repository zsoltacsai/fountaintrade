# syntax=docker/dockerfile:1

ARG PHP_VERSION=8.5
ARG NODE_VERSION=24

FROM node:${NODE_VERSION}-bookworm-slim AS node

FROM koalaman/shellcheck:v0.11.0 AS shellcheck

FROM bats/bats:1.13.0 AS bats

FROM php:${PHP_VERSION}-fpm-bookworm AS base

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libicu-dev \
        libzip-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libwebp-dev \
        libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql intl bcmath gd zip pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && php -r 'exit(extension_loaded("Zend OPcache") ? 0 : 1);' \
    && apt-get purge -y --auto-remove libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev \
    && apt-get install -y --no-install-recommends libicu72 libzip4 libpng16-16 libjpeg62-turbo libwebp7 libfreetype6 \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/app.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-www.conf

WORKDIR /var/www/html

FROM base AS dev

COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
COPY --from=shellcheck /bin/shellcheck /usr/local/bin/shellcheck
COPY --from=bats /opt/bats /opt/bats
RUN apt-get update \
    && apt-get install -y --no-install-recommends jq mariadb-client \
    && rm -rf /var/lib/apt/lists/*
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && ln -s /opt/bats/bin/bats /usr/local/bin/bats \
    && cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
COPY docker/php/dev.ini /usr/local/etc/php/conf.d/zz-dev.ini

ENV COMPOSER_HOME=/tmp/composer \
    npm_config_cache=/tmp/npm

FROM base AS vendor

COPY composer.json composer.lock ./
COPY modules ./modules
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

FROM dev AS assets

COPY --from=vendor /var/www/html/vendor ./vendor
COPY . .
RUN composer dump-autoload --no-dev --no-scripts \
    && npm ci --no-audit --no-fund \
    && APP_ENV=build npm run build

FROM base AS prod

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php/prod.ini /usr/local/etc/php/conf.d/zz-prod.ini

COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=vendor /var/www/html/vendor ./vendor
COPY --chown=www-data:www-data --from=assets /var/www/html/public/build ./public/build
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-scripts \
    && rm -f .env \
    && rm -rf node_modules tests \
    && APP_ENV=build php artisan package:discover --ansi \
    && chown -R www-data:www-data bootstrap/cache storage

USER www-data

COPY --chmod=0755 docker/php/entrypoint-prod.sh /usr/local/bin/ft-entrypoint
COPY --chmod=0755 docker/php/ft-worker /usr/local/bin/ft-worker

ARG FT_VERSION=0.0.0-dev
ARG FT_MIN_UPGRADE_FROM=0.0.0
ARG FT_REQUIRES_MAINTENANCE=false
ARG FT_REVISION=unknown
ARG FT_SOURCE=
ENV FT_VERSION=${FT_VERSION} \
    FT_REVISION=${FT_REVISION}
LABEL org.opencontainers.image.title="fountaintrade-app" \
      org.opencontainers.image.version="${FT_VERSION}" \
      org.opencontainers.image.revision="${FT_REVISION}" \
      org.opencontainers.image.source="${FT_SOURCE}" \
      io.fountaintrade.min-upgrade-from="${FT_MIN_UPGRADE_FROM}" \
      io.fountaintrade.requires-maintenance="${FT_REQUIRES_MAINTENANCE}"

ENTRYPOINT ["ft-entrypoint"]
CMD ["php-fpm"]

FROM nginx:1.30-alpine AS web

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=prod /var/www/html/public /var/www/html/public

ARG FT_VERSION=0.0.0-dev
ARG FT_MIN_UPGRADE_FROM=0.0.0
ARG FT_REQUIRES_MAINTENANCE=false
ARG FT_REVISION=unknown
ARG FT_SOURCE=
LABEL org.opencontainers.image.title="fountaintrade-web" \
      org.opencontainers.image.version="${FT_VERSION}" \
      org.opencontainers.image.revision="${FT_REVISION}" \
      org.opencontainers.image.source="${FT_SOURCE}" \
      io.fountaintrade.min-upgrade-from="${FT_MIN_UPGRADE_FROM}" \
      io.fountaintrade.requires-maintenance="${FT_REQUIRES_MAINTENANCE}"
