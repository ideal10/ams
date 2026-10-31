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
# Nothing in this file reads an .env: the same digest is promoted from staging
# to production.

ARG PHP_EXTENSIONS="gd pdo_mysql mbstring intl bcmath zip pcntl redis opcache"

FROM php:8.5-cli-alpine AS php-cli

ARG PHP_EXTENSIONS
COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions ${PHP_EXTENSIONS}

FROM php-cli AS vendor

WORKDIR /app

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

FROM node:22-alpine AS node-modules

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts

FROM dunglas/frankenphp:php8.5-alpine AS app

ARG PHP_EXTENSIONS
WORKDIR /app

ENV PUPPETEER_SKIP_CHROMIUM_DOWNLOAD=true \
    PUPPETEER_EXECUTABLE_PATH=/usr/bin/chromium-browser

RUN apk add --no-cache \
    supervisor \
    mariadb-client \
    weasyprint \
    nodejs npm \
    chromium \
    just \
    nss freetype harfbuzz ca-certificates ttf-freefont
RUN npm install -g puppeteer --unsafe-perm
RUN install-php-extensions ${PHP_EXTENSIONS}

COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=vendor /app/bootstrap/cache ./bootstrap/cache
COPY --from=node-modules /app/node_modules ./node_modules
RUN cp /usr/local/etc/php/php.ini-production /usr/local/etc/php/php.ini
COPY docker/deploy/php.ini /usr/local/etc/php/conf.d/php.ini
COPY docker/deploy/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/deploy/supervisord.conf /etc/supervisord.conf
COPY docker/deploy/entrypoints/ /entrypoints/
RUN chmod +x /entrypoints/*.sh

# The boot build runs before the web server starts, so allow it time.
HEALTHCHECK --interval=15s --timeout=5s --start-period=300s --retries=3 \
    CMD wget -qO /dev/null http://127.0.0.1/up || exit 1

ENTRYPOINT ["/entrypoints/app-node.sh"]

FROM php-cli AS schedule

WORKDIR /app

COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=vendor /app/bootstrap/cache ./bootstrap/cache
RUN cp /usr/local/etc/php/php.ini-production /usr/local/etc/php/php.ini
COPY docker/deploy/php.ini /usr/local/etc/php/conf.d/php.ini
COPY docker/deploy/entrypoints/ /entrypoints/
RUN chmod +x /entrypoints/*.sh

ENTRYPOINT ["/entrypoints/schedule-node.sh"]
