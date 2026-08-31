FROM php:8.4-fpm-alpine AS vendor

WORKDIR /app

COPY --from=mlocati/php-extension-installer:latest \
    /usr/bin/install-php-extensions \
    /usr/local/bin/
RUN install-php-extensions \
    gd \
    pdo_mysql \
    mbstring \
    intl \
    bcmath \
    zip \
    pcntl \
    redis
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-scripts
COPY .env.example .env
COPY . .
RUN composer dump-autoload \
    --optimize

RUN php artisan wayfinder:generate

RUN apk add --no-cache \
    nodejs \
    npm

COPY package*.json ./
RUN npm ci
RUN npm run build

FROM dunglas/frankenphp:php8.4-alpine

WORKDIR /app

ENV PUPPETEER_SKIP_CHROMIUM_DOWNLOAD=true \
    PUPPETEER_EXECUTABLE_PATH=/usr/bin/chromium-browser

RUN apk add --no-cache \
    mariadb-client \
    weasyprint \
    nodejs npm \
    chromium \
    just \
    nss freetype harfbuzz ca-certificates ttf-freefont
RUN npm install -g puppeteer --unsafe-perm
RUN install-php-extensions \
    gd \
    pdo_mysql \
    mbstring \
    intl \
    bcmath \
    zip \
    pcntl \
    redis \
    opcache
COPY .env.example .env
COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=vendor /app/public/build ./public/build
RUN cp /usr/local/etc/php/php.ini-production /usr/local/etc/php/php.ini
COPY docker/deploy/php.ini /usr/local/etc/php/conf.d/php.ini
COPY docker/deploy/Caddyfile /etc/frankenphp/Caddyfile
RUN php artisan optimize:clear && \
    php artisan view:cache
COPY docker/deploy/entrypoints/ /entrypoints/
RUN chmod +x /entrypoints/*.sh

ENTRYPOINT ["/entrypoints/app.sh"]
