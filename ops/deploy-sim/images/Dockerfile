# syntax=docker/dockerfile:1

ARG BASE_APP=ft-deploy-sim/app:base
ARG BASE_WEB=ft-deploy-sim/web:base

FROM ${BASE_APP} AS release-files

FROM release-files AS expand-files
COPY --chown=www-data:www-data migrations/2026_11_28_100000_create_sim_notes_table.php database/migrations/

FROM expand-files AS broken-redis-files
RUN sed -i "s/env('REDIS_HOST', '127.0.0.1')/'redis-unreachable.invalid'/" config/database.php \
    && grep -q "redis-unreachable.invalid" config/database.php

FROM expand-files AS contract-files
COPY --chown=www-data:www-data migrations/2026_11_28_110000_drop_sim_notes_body.php database/migrations/

FROM ${BASE_WEB} AS web-files

FROM release-files AS release
ARG FT_VERSION
ARG FT_MIN_UPGRADE_FROM
LABEL org.opencontainers.image.version="${FT_VERSION}" io.fountaintrade.min-upgrade-from="${FT_MIN_UPGRADE_FROM}"

FROM expand-files AS expand
ARG FT_VERSION
ARG FT_MIN_UPGRADE_FROM
LABEL org.opencontainers.image.version="${FT_VERSION}" io.fountaintrade.min-upgrade-from="${FT_MIN_UPGRADE_FROM}"

FROM broken-redis-files AS broken-redis
ARG FT_VERSION
ARG FT_MIN_UPGRADE_FROM
LABEL org.opencontainers.image.version="${FT_VERSION}" io.fountaintrade.min-upgrade-from="${FT_MIN_UPGRADE_FROM}"

FROM contract-files AS contract
ARG FT_VERSION
ARG FT_MIN_UPGRADE_FROM
LABEL org.opencontainers.image.version="${FT_VERSION}" io.fountaintrade.min-upgrade-from="${FT_MIN_UPGRADE_FROM}"

FROM web-files AS web
ARG FT_VERSION
ARG FT_MIN_UPGRADE_FROM
LABEL org.opencontainers.image.version="${FT_VERSION}" io.fountaintrade.min-upgrade-from="${FT_MIN_UPGRADE_FROM}"
