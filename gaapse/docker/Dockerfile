# syntax=docker/dockerfile:1

# Single PHP pin: builder uses php:${PHP_VERSION}-cli-alpine; Alpine runtime uses apk
# packages php${MAJMIN}-* (8.4 → php84) and /etc/php${MAJMIN}/conf.d/.
#
# PHP vs Alpine (apk runtime — check with: apk search php${MAJMIN}-apache2):
#   8.3, 8.4  →  ALPINE_VERSION=3.24 (default)
#   8.5       →  ALPINE_VERSION=edge   (php85-opcache apk may be absent — OPcache is built-in)
ARG PHP_VERSION=8.5
ARG ALPINE_VERSION=3.24
ARG GIT_COMMIT=unknown
ARG GAAPSE_GIT_URL=https://gitlab.girondenumerique.fr/GirNumOpenSource/gaapse.git
ARG GAAPSE_GIT_REF=main
ARG HELP_CENTERS_GIT_URL=https://gitlab.girondenumerique.fr/GirNumOpenSource/help-centers.git
ARG HELP_CENTERS_GIT_REF=main
ARG HELP_CENTERS_SLUG=gaapse
ARG HELP_CENTERS_ENABLED=1

# -----------------------------------------------------------------------------
# Stage 1a — Local builder (checkout build context)
# -----------------------------------------------------------------------------
FROM php:${PHP_VERSION}-cli-alpine AS builder

SHELL ["/bin/ash", "-eo", "pipefail", "-c"]

ARG GIT_COMMIT
ARG HELP_CENTERS_GIT_URL
ARG HELP_CENTERS_GIT_REF
ARG HELP_CENTERS_SLUG
ARG HELP_CENTERS_ENABLED

ENV HELP_CENTERS_GIT_URL=${HELP_CENTERS_GIT_URL} \
    HELP_CENTERS_GIT_REF=${HELP_CENTERS_GIT_REF} \
    HELP_CENTERS_SLUG=${HELP_CENTERS_SLUG} \
    HELP_CENTERS_ENABLED=${HELP_CENTERS_ENABLED}

RUN apk add --no-cache \
        ca-certificates \
        curl \
        git \
        git-lfs \
        unzip \
        libzip-dev \
    && docker-php-ext-install zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_CACHE_DIR=/tmp/composer-cache

WORKDIR /app

COPY composer.json composer.lock ./

# Composer 2.10+ disables dist→git fallback by default. Re-enable in the image only
# (not in composer.json) so a GitHub codeload 429 still attempts a git clone.
RUN --mount=type=secret,id=composer_auth,required=false,env=COMPOSER_AUTH \
    --mount=type=cache,target=/tmp/composer-cache \
    composer config --no-interaction source-fallback true \
    && composer install \
        --no-dev \
        --no-scripts \
        --prefer-dist \
        --optimize-autoloader \
        --classmap-authoritative \
        --no-interaction

COPY bin/ bin/
COPY public/ public/
COPY src/ src/
COPY templates/ templates/
COPY --chmod=755 docker/addons/inject_help_centers.sh /usr/local/bin/inject_help_centers.sh

RUN --mount=type=secret,id=gitlab_token,required=false \
    inject_help_centers.sh /app

RUN --mount=type=cache,target=/tmp/composer-cache \
    composer dump-autoload \
        --optimize \
        --classmap-authoritative \
        --no-dev \
        --no-interaction \
    && rm -rf vendor/bin \
    && find vendor -type d -name .git -prune -exec rm -rf {} + \
    && cp src/App/Settings/conf/.htaccess public/.htaccess \
    && sed -i "s/##GIT_COMMIT_HASH##/${GIT_COMMIT}/" public/.htaccess \
    && sed -i '15s/^/#/' public/.htaccess \
    && sed -i '16s/^/#/' public/.htaccess \
    && mkdir -p var/logs var/cache/twig \
    && chmod +x bin/console.php

# -----------------------------------------------------------------------------
# Stage 1b — Release compositor (git clone + composer, CI / prod)
# -----------------------------------------------------------------------------
FROM php:${PHP_VERSION}-cli-alpine AS compositor

SHELL ["/bin/ash", "-eo", "pipefail", "-c"]

ARG GAAPSE_GIT_URL
ARG GAAPSE_GIT_REF
ARG HELP_CENTERS_GIT_URL
ARG HELP_CENTERS_GIT_REF
ARG HELP_CENTERS_SLUG
ARG HELP_CENTERS_ENABLED

ENV HELP_CENTERS_GIT_URL=${HELP_CENTERS_GIT_URL} \
    HELP_CENTERS_GIT_REF=${HELP_CENTERS_GIT_REF} \
    HELP_CENTERS_SLUG=${HELP_CENTERS_SLUG} \
    HELP_CENTERS_ENABLED=${HELP_CENTERS_ENABLED}

RUN apk add --no-cache \
        ca-certificates \
        curl \
        git \
        git-lfs \
        unzip \
        libzip-dev \
    && docker-php-ext-install zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --chmod=755 docker/addons/inject_help_centers.sh /usr/local/bin/inject_help_centers.sh

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_CACHE_DIR=/tmp/composer-cache

WORKDIR /src/gaapse

RUN --mount=type=secret,id=gitlab_token,required=false \
    --mount=type=secret,id=composer_auth,required=false,env=COMPOSER_AUTH \
    --mount=type=cache,target=/tmp/composer-cache \
    set -e; \
    CLONE_URL="${GAAPSE_GIT_URL}"; \
    if [ -f /run/secrets/gitlab_token ]; then \
        TOKEN="$(cat /run/secrets/gitlab_token)"; \
        CLONE_URL="$(printf '%s' "${GAAPSE_GIT_URL}" | sed "s#https://#https://gitlab-ci-token:${TOKEN}@#")"; \
    fi; \
    git clone "${CLONE_URL}" .; \
    git checkout "${GAAPSE_GIT_REF}"; \
    GIT_COMMIT="$(git rev-parse --short HEAD)"; \
    composer config --no-interaction source-fallback true; \
    composer install \
        --no-dev \
        --no-scripts \
        --prefer-dist \
        --optimize-autoloader \
        --classmap-authoritative \
        --no-interaction; \
    composer dump-autoload \
        --optimize \
        --classmap-authoritative \
        --no-dev \
        --no-interaction; \
    rm -rf vendor/bin; \
    find vendor -type d -name .git -prune -exec rm -rf {} +; \
    cp src/App/Settings/conf/.htaccess public/.htaccess; \
    sed -i "s/##GIT_COMMIT_HASH##/${GIT_COMMIT}/" public/.htaccess; \
    sed -i '15s/^/#/' public/.htaccess; \
    sed -i '16s/^/#/' public/.htaccess; \
    mkdir -p var/logs var/cache/twig; \
    inject_help_centers.sh /src/gaapse; \
    chmod +x bin/console.php

# -----------------------------------------------------------------------------
# Stage 2a — Shared PHP CLI + extensions (no Apache, no app tree)
# -----------------------------------------------------------------------------
FROM alpine:${ALPINE_VERSION} AS php-runtime

SHELL ["/bin/ash", "-eo", "pipefail", "-c"]

ARG PHP_VERSION
ARG ALPINE_VERSION

COPY docker/configs/php-production.ini /tmp/gaapse-php-production.ini
COPY docker/configs/opcache.ini /tmp/gaapse-opcache.ini

RUN set -e; \
    PHP_MAJMIN="$(printf '%s' "${PHP_VERSION}" | tr -d '.')"; \
    PHP_CLI_APK="php${PHP_MAJMIN}"; \
    apk update; \
    if ! apk info --quiet "${PHP_CLI_APK}" 2>/dev/null; then \
        echo "ERROR: ${PHP_CLI_APK} is not in Alpine ${ALPINE_VERSION} repositories." >&2; \
        echo "PHP ${PHP_VERSION} runtime needs a newer Alpine (try ALPINE_VERSION=edge) or lower PHP_VERSION." >&2; \
        apk search "^php${PHP_MAJMIN}-" 2>/dev/null | head -3 >&2 || true; \
        exit 1; \
    fi; \
    apk add --no-cache \
        bash \
        ca-certificates \
        tzdata \
        "${PHP_CLI_APK}" \
        "php${PHP_MAJMIN}-ctype" \
        "php${PHP_MAJMIN}-curl" \
        "php${PHP_MAJMIN}-dom" \
        "php${PHP_MAJMIN}-fileinfo" \
        "php${PHP_MAJMIN}-iconv" \
        "php${PHP_MAJMIN}-intl" \
        "php${PHP_MAJMIN}-json" \
        "php${PHP_MAJMIN}-ldap" \
        "php${PHP_MAJMIN}-mbstring" \
        "php${PHP_MAJMIN}-openssl" \
        "php${PHP_MAJMIN}-phar" \
        "php${PHP_MAJMIN}-session" \
        "php${PHP_MAJMIN}-tokenizer" \
        "php${PHP_MAJMIN}-xml"; \
    if apk info --quiet "php${PHP_MAJMIN}-opcache" 2>/dev/null; then \
        apk add --no-cache "php${PHP_MAJMIN}-opcache"; \
    fi; \
    ln -sf "/usr/bin/php${PHP_MAJMIN}" /usr/bin/php \
    && cp /tmp/gaapse-php-production.ini "/etc/php${PHP_MAJMIN}/conf.d/99-gaapse.ini" \
    && cp /tmp/gaapse-opcache.ini "/etc/php${PHP_MAJMIN}/conf.d/10-opcache.ini" \
    && rm /tmp/gaapse-php-production.ini /tmp/gaapse-opcache.ini \
    && ln -sf /usr/share/zoneinfo/Europe/Paris /etc/localtime

# -----------------------------------------------------------------------------
# Stage 2b — Webapp OS (Apache + PHP module)
# -----------------------------------------------------------------------------
FROM php-runtime AS webapp-os

SHELL ["/bin/ash", "-eo", "pipefail", "-c"]

ARG PHP_VERSION

LABEL org.opencontainers.image.title="gaapse-webapp" \
      org.opencontainers.image.description="GAAPSE web application" \
      maintainer="Gironde Numérique <services@girondenumerique.fr>"

COPY docker/configs/httpd.conf /etc/apache2/httpd.conf
COPY docker/configs/proxy-forwarded.conf /etc/apache2/conf.d/proxy-forwarded.conf
COPY docker/addons/mininit_webapp /opt/mininit_webapp

# openssh-client: altchgpass_syno runs only in this image (Apache password change).
# The script forces HOME=/home/www-data, so the client key is mounted there.
RUN set -e; \
    PHP_MAJMIN="$(printf '%s' "${PHP_VERSION}" | tr -d '.')"; \
    apk add --no-cache \
        apache2 \
        openssh-client \
        "php${PHP_MAJMIN}-apache2"; \
    mkdir -p /home/apache /home/www-data/.ssh /run/apache2 \
    && chown apache:apache /home/apache /home/www-data /home/www-data/.ssh \
    && chmod 755 /home/www-data \
    && chmod 700 /home/www-data/.ssh \
    && sed -i 's|/var/www:/sbin/nologin|/home/apache:/bin/bash|' /etc/passwd

# -----------------------------------------------------------------------------
# Stage 2c — Worker OS (PHP CLI + supercronic, no Apache)
# -----------------------------------------------------------------------------
FROM php-runtime AS worker-os

SHELL ["/bin/ash", "-eo", "pipefail", "-c"]

LABEL org.opencontainers.image.title="gaapse-worker" \
      org.opencontainers.image.description="GAAPSE scheduled console worker" \
      maintainer="Gironde Numérique <services@girondenumerique.fr>"

ENV SUPERCRONIC_URL=https://github.com/aptible/supercronic/releases/download/v0.2.48/supercronic-linux-amd64 \
    SUPERCRONIC_SHA1SUM=016b7c9aebfc8d9fd9526e8ba33b191fc524485f \
    SUPERCRONIC=supercronic-linux-amd64

RUN apk add --no-cache curl flock \
 && curl -fsSLO "${SUPERCRONIC_URL}" \
 && echo "${SUPERCRONIC_SHA1SUM}  ${SUPERCRONIC}" | sha1sum -c - \
 && chmod +x "${SUPERCRONIC}" \
 && mv "${SUPERCRONIC}" "/usr/local/bin/${SUPERCRONIC}" \
 && ln -sf "/usr/local/bin/${SUPERCRONIC}" /usr/local/bin/supercronic \
 && apk del curl \
 && addgroup -S apache \
 && adduser -S -D -h /home/apache -s /bin/bash -G apache apache \
 && mkdir -p /home/apache \
 && chown apache:apache /home/apache

# -----------------------------------------------------------------------------
# Stage 3a — Local webapp (./builder -B -l, Compose dev)
# -----------------------------------------------------------------------------
FROM webapp-os AS runtime

WORKDIR /var/www/localhost/htdocs

COPY --from=builder --chown=apache:apache /app/bin ./bin
COPY --from=builder --chown=apache:apache /app/content ./content
COPY --from=builder --chown=apache:apache /app/public ./public
COPY --from=builder --chown=apache:apache /app/src ./src
COPY --from=builder --chown=apache:apache /app/templates ./templates
COPY --from=builder --chown=apache:apache /app/vendor ./vendor
COPY --from=builder --chown=apache:apache /app/var ./var

RUN chmod +x /opt/mininit_webapp bin/console.php

# Logs only: compose mounts a named volume here. Twig cache (var/cache) stays in
# the container writable layer so it is discarded with the container (no anonymous volume).
VOLUME ["/var/www/localhost/htdocs/var/logs"]

EXPOSE 80

ENTRYPOINT ["/opt/mininit_webapp"]

# -----------------------------------------------------------------------------
# Stage 3b — Release webapp (./builder -B, GitLab CI on tags)
# -----------------------------------------------------------------------------
FROM webapp-os AS runtime-release

WORKDIR /var/www/localhost/htdocs

COPY --from=compositor --chown=apache:apache /src/gaapse/bin ./bin
COPY --from=compositor --chown=apache:apache /src/gaapse/content ./content
COPY --from=compositor --chown=apache:apache /src/gaapse/public ./public
COPY --from=compositor --chown=apache:apache /src/gaapse/src ./src
COPY --from=compositor --chown=apache:apache /src/gaapse/templates ./templates
COPY --from=compositor --chown=apache:apache /src/gaapse/vendor ./vendor
COPY --from=compositor --chown=apache:apache /src/gaapse/var ./var

RUN chmod +x /opt/mininit_webapp bin/console.php

VOLUME ["/var/www/localhost/htdocs/var/logs"]

EXPOSE 80

ENTRYPOINT ["/opt/mininit_webapp"]

# -----------------------------------------------------------------------------
# Stage 3c — Local worker (supercronic + console; no Apache, no public/)
# -----------------------------------------------------------------------------
FROM worker-os AS worker

WORKDIR /var/www/localhost/htdocs

COPY --from=builder --chown=apache:apache /app/bin ./bin
COPY --from=builder --chown=apache:apache /app/src ./src
COPY --from=builder --chown=apache:apache /app/templates ./templates
COPY --from=builder --chown=apache:apache /app/vendor ./vendor
COPY --from=builder --chown=apache:apache /app/var ./var
COPY docker/configs/crontab.jobs /etc/gaapse/crontab.jobs
COPY docker/addons/worker_entrypoint /opt/worker_entrypoint
COPY docker/addons/run_cron_job /opt/run_cron_job

RUN chmod +x /opt/worker_entrypoint /opt/run_cron_job bin/console.php

VOLUME ["/var/www/localhost/htdocs/var/logs"]

ENTRYPOINT ["/opt/worker_entrypoint"]

# -----------------------------------------------------------------------------
# Stage 3d — Release worker (CI / prod)
# -----------------------------------------------------------------------------
FROM worker-os AS worker-release

WORKDIR /var/www/localhost/htdocs

COPY --from=compositor --chown=apache:apache /src/gaapse/bin ./bin
COPY --from=compositor --chown=apache:apache /src/gaapse/src ./src
COPY --from=compositor --chown=apache:apache /src/gaapse/templates ./templates
COPY --from=compositor --chown=apache:apache /src/gaapse/vendor ./vendor
COPY --from=compositor --chown=apache:apache /src/gaapse/var ./var
COPY docker/configs/crontab.jobs /etc/gaapse/crontab.jobs
COPY docker/addons/worker_entrypoint /opt/worker_entrypoint
COPY docker/addons/run_cron_job /opt/run_cron_job

RUN chmod +x /opt/worker_entrypoint /opt/run_cron_job bin/console.php

VOLUME ["/var/www/localhost/htdocs/var/logs"]

ENTRYPOINT ["/opt/worker_entrypoint"]

# -----------------------------------------------------------------------------
# Stage 4 — Dev runtime (Compose + Xdebug)
# -----------------------------------------------------------------------------
FROM runtime AS dev

SHELL ["/bin/ash", "-eo", "pipefail", "-c"]

ARG PHP_VERSION

COPY docker/configs/xdebug.ini /tmp/gaapse-xdebug.ini

RUN set -e; \
    PHP_MAJMIN="$(printf '%s' "${PHP_VERSION}" | tr -d '.')"; \
    apk add --no-cache "php${PHP_MAJMIN}-pecl-xdebug" \
    && cp /tmp/gaapse-xdebug.ini "/etc/php${PHP_MAJMIN}/conf.d/99-xdebug.ini" \
    && rm /tmp/gaapse-xdebug.ini
