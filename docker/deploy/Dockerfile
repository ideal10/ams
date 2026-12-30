# AMS production images. One build produces two targets from the same code:
#
#   app       FrankenPHP web server and queue workers under supervisord. Meant
#             to run as N replicas behind the load balancer. Wayfinder routes
#             and Vite assets are built when the container boots, from that
#             environment's runtime variables, so the image carries no
#             per-environment configuration.
#   schedule  PHP CLI only: runs migrations on boot, then the scheduler.
#             Exactly one per environment.
#
# Both targets share the php stage, so the PHP extensions are compiled once.
# Nothing in this file reads an .env: the same digest is promoted from staging
# to production.

ARG PHP_EXTENSIONS="gd pdo_mysql mbstring intl bcmath zip pcntl opcache"
ARG PHPREDIS_VERSION=6.4.0

# FrankenPHP's image also ships the php CLI, which the vendor and schedule
# stages use.
FROM dunglas/frankenphp:php8.6-alpine AS php

ARG PHP_EXTENSIONS
ARG PHPREDIS_VERSION
WORKDIR /app

COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions ${PHP_EXTENSIONS}
# PHP 8.6 images ship without PECL, which install-php-extensions needs for
# redis: build phpredis from its release.
RUN apk add --no-cache --virtual .phpredis-build $PHPIZE_DEPS \
    && mkdir /tmp/phpredis \
    && wget -qO- "https://github.com/phpredis/phpredis/archive/refs/tags/${PHPREDIS_VERSION}.tar.gz" \
        | tar xz -C /tmp/phpredis --strip-components=1 \
    && cd /tmp/phpredis \
    && phpize && ./configure && make -j"$(nproc)" && make install \
    && docker-php-ext-enable redis \
    && cd / && rm -rf /tmp/phpredis \
    && apk del .phpredis-build
RUN cp /usr/local/etc/php/php.ini-production /usr/local/etc/php/php.ini
COPY docker/deploy/php.ini /usr/local/etc/php/conf.d/php.ini

FROM php AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-autoloader \
    --no-scripts
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-interaction

FROM php AS schedule

COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=vendor /app/bootstrap/cache ./bootstrap/cache
COPY docker/deploy/entrypoints/ /entrypoints/
RUN chmod +x /entrypoints/*.sh

# The base image probes FrankenPHP's admin port, which this node never opens.
HEALTHCHECK NONE

ENTRYPOINT ["/entrypoints/schedule-node.sh"]
CMD []

FROM php AS app

# Node 26 (Alpine's LTS) from Alpine's own repository, matching docker/dev and CI. dompdf
# renders the PDFs with nothing beyond the gd extension; qpdf merges the
# persuasive invoice PDFs into one bundle (GenerateMassPersuasiveInvoiceDocuments).
RUN apk add --no-cache \
    'nodejs~26' \
    npm \
    supervisor \
    mariadb-client \
    just \
    qpdf \
    ca-certificates

COPY .npmrc package.json package-lock.json ./
RUN npm ci --ignore-scripts

COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=vendor /app/bootstrap/cache ./bootstrap/cache
COPY docker/deploy/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/deploy/supervisord.conf /etc/supervisord.conf
COPY docker/deploy/entrypoints/ /entrypoints/
RUN chmod +x /entrypoints/*.sh

# The boot build runs before the web server starts, so allow it time.
HEALTHCHECK --interval=15s --timeout=5s --start-period=300s --retries=3 \
    CMD wget -qO /dev/null http://127.0.0.1/up || exit 1

ENTRYPOINT ["/entrypoints/app-node.sh"]
CMD []
