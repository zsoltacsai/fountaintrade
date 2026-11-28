FROM rclone/rclone:1.71.2 AS rclone

FROM mariadb:12.3.3

RUN apt-get update \
    && apt-get install -y --no-install-recommends age jq \
    && rm -rf /var/lib/apt/lists/*

COPY --from=rclone /usr/local/bin/rclone /usr/local/bin/rclone

LABEL org.opencontainers.image.title="fountaintrade-backup-tools" \
      org.opencontainers.image.version="1"
