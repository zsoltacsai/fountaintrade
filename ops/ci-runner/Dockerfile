ARG RUNNER_VERSION=2.338.2
ARG COMPOSE_VERSION=5.7.1

FROM docker/compose-bin:v${COMPOSE_VERSION} AS compose

FROM ghcr.io/actions/actions-runner:${RUNNER_VERSION}

USER root

COPY --from=compose /docker-compose /usr/local/lib/docker/cli-plugins/docker-compose

RUN sed -i '/^%sudo/d' /etc/sudoers \
    && gpasswd -d runner sudo \
    && gpasswd -d runner docker \
    && install -d -o runner -g runner -m 0700 /runner/state \
    && install -d -o runner -g runner -m 0755 /runner/work

COPY --chmod=0755 entrypoint.sh /opt/ci-runner/entrypoint.sh
COPY --chmod=0755 hooks/ /opt/ci-runner/hooks/

USER runner
WORKDIR /home/runner

ENTRYPOINT ["/opt/ci-runner/entrypoint.sh"]
CMD ["run"]
