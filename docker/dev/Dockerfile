FROM ubuntu:24.04

ARG WWWGROUP
ARG NODE_VERSION=26
ARG MYSQL_CLIENT="mysql-client"

WORKDIR /var/www/html

ENV DEBIAN_FRONTEND=noninteractive
ENV TZ=UTC
ENV SUPERVISOR_PHP_COMMAND="/usr/bin/php -d variables_order=EGPCS /var/www/html/artisan serve --host=0.0.0.0 --port=80"
ENV SUPERVISOR_PHP_USER="sail"
ENV SUPERVISOR_PHP_QUEUE_COMMAND="/usr/bin/php -d variables_order=EGPCS -d memory_limit=2G /var/www/html/artisan queue:work --timeout=0 --sleep=3 --tries=3"
ENV SUPERVISOR_NPM_COMMAND="/usr/bin/npm run --prefix /var/www/html/ dev"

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
        php8.5-cli php8.5-dev \
        php8.5-pgsql php8.5-sqlite3 php8.5-gd \
        php8.5-curl php8.5-mongodb \
        php8.5-imap php8.5-mysql php8.5-mbstring \
        php8.5-xml php8.5-zip php8.5-bcmath php8.5-soap \
        php8.5-intl php8.5-readline \
        php8.5-ldap \
        php8.5-msgpack php8.5-igbinary php8.5-redis php8.5-swoole \
        php8.5-memcached php8.5-pcov php8.5-imagick php8.5-xdebug

# Composer
RUN curl -sLS https://getcomposer.org/installer \
    | php -- --install-dir=/usr/bin/ --filename=composer

# Node.js
RUN curl -fsSL "https://deb.nodesource.com/setup_$NODE_VERSION.x" | bash - \
    && apt-get update \
    && apt-get install -y --no-install-recommends nodejs \
    && corepack enable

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

RUN setcap "cap_net_bind_service=+ep" /usr/bin/php8.5

RUN userdel -r ubuntu
RUN groupadd --force -g $WWWGROUP sail
RUN useradd -ms /bin/bash --no-user-group -g $WWWGROUP -u 1337 sail

COPY start-container /usr/local/bin/start-container
COPY supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY php.ini /etc/php/8.5/cli/conf.d/99-sail.ini
RUN chmod +x /usr/local/bin/start-container

EXPOSE 80/tcp

ENTRYPOINT ["start-container"]
