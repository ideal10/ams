FROM php:8.4-fpm-alpine AS vendor

WORKDIR /app

RUN apk add --no-cache \
    git \
    unzip \
    curl \
    icu-dev \
    libzip-dev \
    oniguruma-dev \
    freetype-dev \
    libjpeg-turbo-dev \
    libpng-dev \
    $PHPIZE_DEPS
RUN docker-php-ext-configure gd \
    --with-freetype \
    --with-jpeg
RUN docker-php-ext-install \
    gd \
    pdo_mysql \
    mbstring \
    intl \
    bcmath \
    zip \
    pcntl
RUN pecl install redis \
    && docker-php-ext-enable redis
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
COPY .env.build .env
COPY . .
RUN composer install \
    --no-dev \
    --optimize-autoloader \
    --no-interaction \
    --prefer-dist

FROM node:20-alpine AS frontend

WORKDIR /app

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
COPY docker/deploy/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

ENTRYPOINT ["/entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
