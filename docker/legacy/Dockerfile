FROM php:7.4-fpm

# Install required extensions
RUN apt-get update && apt-get install -y \
    libzip-dev unzip \
    && docker-php-ext-install mysqli pdo pdo_mysql

# Install Xdebug
RUN pecl install xdebug-3.1.6 \
    && docker-php-ext-enable xdebug

# Copy custom ini settings
COPY php.ini /usr/local/etc/php/conf.d/custom-legacy.ini

# Initialization script
COPY init-app.sh /usr/local/bin/init-app.sh
RUN chmod +x /usr/local/bin/init-app.sh

# Set working directory
WORKDIR /var/www/html

ENTRYPOINT ["/usr/local/bin/init-app.sh"]
CMD ["php-fpm"]
