FROM ubuntu:24.04

ARG WWWGROUP
ARG NODE_VERSION=26
ARG MYSQL_CLIENT="mysql-client"
ARG PHPREDIS_VERSION=6.4.0
ARG XDEBUG_VERSION=3.6.0alpha1

WORKDIR /app

ENV DEBIAN_FRONTEND=noninteractive
ENV TZ=UTC
ENV SUPERVISOR_PHP_COMMAND="/usr/bin/php -d variables_order=EGPCS /app/artisan serve --host=0.0.0.0 --port=80"
ENV SUPERVISOR_PHP_USER="sail"
ENV SUPERVISOR_PHP_QUEUE_COMMAND="/usr/bin/php -d variables_order=EGPCS -d memory_limit=2G /app/artisan queue:work --timeout=0 --sleep=3 --tries=3"
ENV SUPERVISOR_PHP_BRIDGE_COMMAND="/usr/bin/php -d variables_order=EGPCS /app/artisan queue:work --queue=financiero --timeout=60 --sleep=1 --tries=1"
ENV SUPERVISOR_NPM_COMMAND="/usr/bin/npm run --prefix /app/ dev"

RUN ln -snf /usr/share/zoneinfo/$TZ /etc/localtime && echo $TZ > /etc/timezone

RUN echo "Acquire::http::Pipeline-Depth 0;" > /etc/apt/apt.conf.d/99custom && \
    echo "Acquire::http::No-Cache true;" >> /etc/apt/apt.conf.d/99custom && \
    echo "Acquire::BrokenProxy    true;" >> /etc/apt/apt.conf.d/99custom

# Base dependencies
RUN apt-get update && apt-get install -y --no-install-recommends \
    gnupg gosu lsb-release curl ca-certificates zip unzip git supervisor sqlite3 \
    libcap2-bin libpng-dev python3 dnsutils librsvg2-bin fswatch ffmpeg nano software-properties-common just

# PHP (Ondrej PPA)
RUN LC_ALL=C.UTF-8 add-apt-repository ppa:ondrej/php \
    && apt-get update \
    && apt-get install -y --no-install-recommends \
        php8.6-cli php8.6-dev make g++ \
        php8.6-pgsql php8.6-sqlite3 php8.6-gd \
        php8.6-curl php8.6-mysql php8.6-mbstring \
        php8.6-xml php8.6-zip php8.6-bcmath php8.6-soap \
        php8.6-intl php8.6-readline php8.6-ldap

# The PPA has no redis or Xdebug for PHP 8.6 yet: build them from their
# releases. Xdebug supports 8.6 from 3.6, still an alpha.
RUN for source in phpredis/phpredis/archive/refs/tags/$PHPREDIS_VERSION \
        xdebug/xdebug/archive/refs/tags/$XDEBUG_VERSION; do \
        mkdir /tmp/extension \
        && curl -fsSL "https://github.com/$source.tar.gz" | tar xz -C /tmp/extension --strip-components=1 \
        && (cd /tmp/extension && phpize && ./configure && make -j"$(nproc)" && make install) \
        && rm -rf /tmp/extension || exit 1; \
    done \
    && echo "extension=redis.so" > /etc/php/8.6/mods-available/redis.ini \
    && echo "zend_extension=xdebug.so" > /etc/php/8.6/mods-available/xdebug.ini \
    && phpenmod -v 8.6 redis xdebug

# Composer
RUN curl -sLS https://getcomposer.org/installer \
    | php -- --install-dir=/usr/bin/ --filename=composer

# Node.js
RUN curl -fsSL "https://deb.nodesource.com/setup_$NODE_VERSION.x" | bash - \
    && apt-get update \
    && apt-get install -y --no-install-recommends nodejs

# MySQL client + WeasyPrint + qpdf (merges persuasive invoice PDF bundles)
RUN apt-get update && apt-get install -y --no-install-recommends \
    $MYSQL_CLIENT \
    weasyprint \
    qpdf \
    && rm -rf /var/lib/apt/lists/*

# Puppeteer (global) + Chromium dependencies
RUN apt-get update && apt-get install -y --no-install-recommends \
    libatk1.0-0 libatk-bridge2.0-0 libcups2 libdrm2 libxkbcommon0 \
    libxcomposite1 libxdamage1 libxfixes3 libxrandr2 libgbm1 libasound2t64 \
    && rm -rf /var/lib/apt/lists/*
RUN npm install -g puppeteer --unsafe-perm

RUN setcap "cap_net_bind_service=+ep" /usr/bin/php8.6

RUN userdel -r ubuntu
RUN groupadd --force -g $WWWGROUP sail
RUN useradd -ms /bin/bash --no-user-group -g $WWWGROUP -u 1337 sail

COPY start-container /usr/local/bin/start-container
COPY supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY php.ini /etc/php/8.6/cli/conf.d/99-sail.ini
RUN chmod +x /usr/local/bin/start-container

EXPOSE 80/tcp

ENTRYPOINT ["start-container"]
