FROM php:7.4-apache

ARG NODE_VERSION=20

WORKDIR /var/www/html

ENV DEBIAN_FRONTEND=noninteractive
ENV TZ=UTC

RUN ln -snf /usr/share/zoneinfo/$TZ /etc/localtime && echo $TZ > /etc/timezone

RUN echo "Acquire::http::Pipeline-Depth 0;" > /etc/apt/apt.conf.d/99custom && \
    echo "Acquire::http::No-Cache true;" >> /etc/apt/apt.conf.d/99custom && \
    echo "Acquire::BrokenProxy    true;" >> /etc/apt/apt.conf.d/99custom

# Base dependencies
RUN apt-get update && apt-get install -y --no-install-recommends \
    gnupg gosu curl ca-certificates zip unzip git supervisor sqlite3 pkg-config \
    libcap2-bin libpng-dev python3 dnsutils librsvg2-bin fswatch ffmpeg nano \
    libjpeg62-turbo-dev libfreetype6-dev libonig-dev libxml2-dev libzip-dev zlib1g-dev

# Composer
RUN curl -sLS https://getcomposer.org/installer \
    | php -- --install-dir=/usr/bin/ --filename=composer

# Node.js
RUN curl -fsSL "https://deb.nodesource.com/setup_$NODE_VERSION.x" | bash - \
    && apt-get update \
    && apt-get install -y --no-install-recommends nodejs \
    && corepack enable \
    && rm -rf /var/lib/apt/lists/*

# PHP extensions
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        mbstring \
        xml \
        xmlwriter \
        zip \
        gd \
        mysqli \
        pdo \
        pdo_mysql

RUN pecl install xdebug-3.1.6 \
    && docker-php-ext-enable xdebug

RUN a2enmod rewrite

RUN sed -i "s|AllowOverride None|AllowOverride All|" /etc/apache2/apache2.conf

COPY php.ini /usr/local/etc/php/conf.d/99-financiero.ini

# Baked outside /var/www/html, which is bind-mounted at runtime (see compose.yaml)
# instead of holding application source in the image: keeps the image itself
# small/stable while the actual app code lives on the host and is editable
# without a rebuild. start-financiero seeds these into the bind-mounted
# checkout on first boot if they're not already there.
RUN curl -sLS https://github.com/PHPOffice/PHPExcel/archive/refs/tags/1.8.2.zip -o /tmp/PHPExcel-1.8.2.zip && \
    unzip -q /tmp/PHPExcel-1.8.2.zip -d /opt/financiero && \
    mv /opt/financiero/PHPExcel-1.8.2 /opt/financiero/PHPExcel && \
    rm /tmp/PHPExcel-1.8.2.zip
COPY db-creds.php /opt/financiero/db-creds.php

COPY start-financiero /usr/local/bin/start-financiero
RUN chmod +x /usr/local/bin/start-financiero

EXPOSE 80/tcp

ENTRYPOINT ["start-financiero"]
