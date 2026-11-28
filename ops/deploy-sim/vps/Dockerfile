FROM docker:29.9.3-dind

RUN apk add --no-cache bash coreutils util-linux jq gzip

RUN mkdir -p /opt/fountaintrade /etc/fountaintrade /var/lib/fountaintrade \
    && ln -s /opt/fountaintrade/ops/deploy/ft-deploy /usr/local/bin/ft-deploy
