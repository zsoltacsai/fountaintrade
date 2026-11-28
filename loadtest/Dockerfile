# syntax=docker/dockerfile:1

ARG BASE_IMAGE=fountaintrade-app:loadtest-base

FROM ${BASE_IMAGE}

USER root

COPY --chown=www-data:www-data src /var/www/html/loadtest/src
COPY --chown=www-data:www-data database /var/www/html/loadtest/database
COPY --chown=www-data:www-data routes.php /var/www/html/loadtest/routes.php
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-www.conf

RUN composer dump-autoload --dev --optimize --classmap-authoritative --no-scripts --no-interaction \
    && chown -R www-data:www-data vendor/composer bootstrap/cache

USER www-data
