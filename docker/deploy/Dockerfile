FROM php:8.4-fpm-alpine AS vendor

WORKDIR /app

COPY --from=mlocati/php-extension-installer:latest \
    /usr/bin/install-php-extensions \
    /usr/local/bin/
RUN install-php-extensions \
    pdo_mysql \
    mbstring \
    intl \
    bcmath \
    zip \
    pcntl \
    gd \
    redis
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-scripts
COPY . .
RUN composer dump-autoload \
    --optimize

FROM node:20-alpine AS frontend

WORKDIR /app

COPY --from=vendor /app/vendor ./vendor
COPY package*.json ./
RUN npm ci
COPY .env.build .env
COPY . .
RUN npm run build

FROM dunglas/frankenphp:php8.4-alpine

WORKDIR /app

RUN apk add --no-cache mariadb-client
RUN install-php-extensions \
    gd \
    pdo_mysql \
    mbstring \
    intl \
    bcmath \
    opcache \
    zip \
    pcntl \
    redis
COPY .env.build .env
COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=frontend /app/public/build ./public/build
RUN cp /usr/local/etc/php/php.ini-production /usr/local/etc/php/php.ini
COPY docker/deploy/php.ini /usr/local/etc/php/conf.d/php.ini
COPY docker/deploy/Caddyfile /etc/frankenphp/Caddyfile
RUN php artisan optimize:clear && \
    php artisan view:cache
COPY docker/deploy/entrypoints/ /entrypoints/
RUN chmod +x /entrypoints/*.sh

ENTRYPOINT ["/entrypoints/app.sh"]
