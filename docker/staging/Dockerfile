FROM php:8.4-cli AS vendor
WORKDIR /app

RUN apt-get update && apt-get install -y \
    unzip libpng-dev libjpeg-dev libfreetype6-dev libzip-dev libicu-dev libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install gd zip \
    && rm -rf /var/lib/apt/lists/*

COPY composer.json composer.lock ./
COPY . .

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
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

RUN --mount=type=secret,id=env \
    cp /run/secrets/env .env && \
    npm run build && \
    rm -f .env

FROM php:8.4-fpm AS app

RUN apt-get update && apt-get install -y \
    mariadb-client libmariadb-dev unzip libpng-dev libjpeg-dev libfreetype6-dev libzip-dev libicu-dev libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install gd zip intl opcache pdo pdo_mysql mysqli \
    && rm -rf /var/lib/apt/lists/*

COPY docker/staging/php.ini /usr/local/etc/php/php.ini

RUN groupadd -g 1000 app && useradd -u 1000 -g app -m app
USER app

WORKDIR /var/www/html

COPY --chown=app:app . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

RUN chmod -R ug+rw storage bootstrap/cache

CMD ["php-fpm"]
