FROM php:7.4-apache

ARG NODE_VERSION=22

WORKDIR /var/www/html

ENV DEBIAN_FRONTEND=noninteractive
ENV TZ=UTC

RUN ln -snf /usr/share/zoneinfo/$TZ /etc/localtime && echo $TZ > /etc/timezone

RUN echo "Acquire::http::Pipeline-Depth 0;" > /etc/apt/apt.conf.d/99custom && \
    echo "Acquire::http::No-Cache true;" >> /etc/apt/apt.conf.d/99custom && \
    echo "Acquire::BrokenProxy    true;" >> /etc/apt/apt.conf.d/99custom

RUN apt-get update && apt-get upgrade -y \
    && mkdir -p /etc/apt/trusted.gpg.d \
    && apt-get install -y gnupg curl ca-certificates zip unzip libonig-dev libzip-dev libxml2-dev libpng-dev libjpeg-dev libfreetype6-dev \
    && curl -sLS https://getcomposer.org/installer | php -- --install-dir=/usr/bin/ --filename=composer \
    && curl -fsSL https://deb.nodesource.com/gpgkey/nodesource-repo.gpg.key | gpg --dearmor -o /etc/apt/trusted.gpg.d/nodesource.gpg \
    && echo "deb [signed-by=/etc/apt/trusted.gpg.d/nodesource.gpg] https://deb.nodesource.com/node_$NODE_VERSION.x nodistro main" > /etc/apt/sources.list.d/nodesource.list \
    && apt-get update \
    && apt-get install -y nodejs \
    && npm install -g npm \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        mbstring \
        xml \
        xmlwriter \
        zip \
        gd \
        mysqli \
        pdo \
        pdo_mysql

RUN apt-get clean && rm -rf /var/lib/apt/lists/*

RUN pecl install xdebug-3.1.6 \
    && docker-php-ext-enable xdebug

RUN a2enmod rewrite

COPY init-app.sh /usr/local/bin/init-app.sh
RUN chmod +x /usr/local/bin/init-app.sh

RUN chown -R www-data:www-data /var/www/html
RUN chmod -R 775 /var/www/html

RUN sed -i 's|AllowOverride None|AllowOverride All|' /etc/apache2/apache2.conf
COPY php.ini /usr/local/etc/php/conf.d/99-legacy.ini

EXPOSE 80/tcp

ENTRYPOINT ["/usr/local/bin/init-app.sh"]
CMD ["apache2-foreground"]
