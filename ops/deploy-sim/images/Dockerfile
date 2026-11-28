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

FROM expand-files AS rename-v1-files
COPY --chown=www-data:www-data migrations/rename/2026_11_28_120000_create_sim_items_table.php database/migrations/
COPY --chown=www-data:www-data app/rename-console.php routes/sim-console.php
COPY --chown=www-data:www-data app/rename-v1.php routes/sim.php
RUN printf "\nrequire __DIR__.'/sim.php';\n" >> routes/web.php \
    && printf "\nrequire __DIR__.'/sim-console.php';\n" >> routes/console.php

FROM rename-v1-files AS rename-v2-files
COPY --chown=www-data:www-data migrations/rename/2026_11_28_121000_add_name_to_sim_items.php database/migrations/
COPY --chown=www-data:www-data app/rename-v2.php routes/sim.php

FROM rename-v2-files AS rename-v3-files
COPY --chown=www-data:www-data app/rename-v3.php routes/sim.php

FROM rename-v3-files AS rename-v4-files
COPY --chown=www-data:www-data migrations/rename/contract/2026_11_28_122000_drop_title_from_sim_items.php database/migrations/contract/

FROM rename-v4-files AS rename-later-files
COPY --chown=www-data:www-data migrations/rename/contract/2026_11_28_123000_drop_note_from_sim_items.php database/migrations/contract/

FROM rename-later-files AS rename-unmarked-files
COPY --chown=www-data:www-data migrations/rename/unmarked/2026_11_28_124000_drop_spare_from_sim_items.php database/migrations/contract/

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

FROM rename-v1-files AS rename-v1
ARG FT_VERSION
ARG FT_MIN_UPGRADE_FROM
ARG FT_RELEASES
RUN printf '{"releases": [%s]}\n' "${FT_RELEASES}" > release-manifest.json
LABEL org.opencontainers.image.version="${FT_VERSION}" io.fountaintrade.min-upgrade-from="${FT_MIN_UPGRADE_FROM}"

FROM rename-v2-files AS rename-v2
ARG FT_VERSION
ARG FT_MIN_UPGRADE_FROM
ARG FT_RELEASES
RUN printf '{"releases": [%s]}\n' "${FT_RELEASES}" > release-manifest.json
LABEL org.opencontainers.image.version="${FT_VERSION}" io.fountaintrade.min-upgrade-from="${FT_MIN_UPGRADE_FROM}"

FROM rename-v3-files AS rename-v3
ARG FT_VERSION
ARG FT_MIN_UPGRADE_FROM
ARG FT_RELEASES
RUN printf '{"releases": [%s]}\n' "${FT_RELEASES}" > release-manifest.json
LABEL org.opencontainers.image.version="${FT_VERSION}" io.fountaintrade.min-upgrade-from="${FT_MIN_UPGRADE_FROM}"

FROM rename-v4-files AS rename-v4
ARG FT_VERSION
ARG FT_MIN_UPGRADE_FROM
ARG FT_RELEASES
RUN printf '{"releases": [%s]}\n' "${FT_RELEASES}" > release-manifest.json
LABEL org.opencontainers.image.version="${FT_VERSION}" io.fountaintrade.min-upgrade-from="${FT_MIN_UPGRADE_FROM}"

FROM rename-later-files AS rename-later
ARG FT_VERSION
ARG FT_MIN_UPGRADE_FROM
ARG FT_RELEASES
RUN printf '{"releases": [%s]}\n' "${FT_RELEASES}" > release-manifest.json
LABEL org.opencontainers.image.version="${FT_VERSION}" io.fountaintrade.min-upgrade-from="${FT_MIN_UPGRADE_FROM}"

FROM rename-unmarked-files AS rename-unmarked
ARG FT_VERSION
ARG FT_MIN_UPGRADE_FROM
ARG FT_RELEASES
RUN printf '{"releases": [%s]}\n' "${FT_RELEASES}" > release-manifest.json
LABEL org.opencontainers.image.version="${FT_VERSION}" io.fountaintrade.min-upgrade-from="${FT_MIN_UPGRADE_FROM}"

FROM web-files AS web
ARG FT_VERSION
ARG FT_MIN_UPGRADE_FROM
LABEL org.opencontainers.image.version="${FT_VERSION}" io.fountaintrade.min-upgrade-from="${FT_MIN_UPGRADE_FROM}"
