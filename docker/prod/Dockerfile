FROM composer:2 AS vendor
WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader

FROM node:22-alpine AS assets
WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY resources ./resources
COPY vite.config.* ./
RUN npm run build

FROM php:8.4-fpm-bookworm AS app

RUN apt-get update && apt-get install -y \
    libpng-dev libzip-dev libicu-dev libonig-dev \
    && docker-php-ext-install \
       pdo pdo_mysql intl zip opcache \
    && rm -rf /var/lib/apt/lists/*

COPY docker/prod/php.ini /usr/local/etc/php/php.ini

RUN groupadd -g 1000 app && useradd -u 1000 -g app -m app
USER app

WORKDIR /var/www/html

COPY --chown=app:app . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

RUN chmod -R ug+rw storage bootstrap/cache

CMD ["php-fpm"]
