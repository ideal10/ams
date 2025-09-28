FROM php:7.4-apache

# Install dependencies and PHP extensions
RUN apt-get update && apt-get install -y \
    libonig-dev \
    libzip-dev \
    libxml2-dev \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        mbstring \
        xml \
        xmlwriter \
        zip \
        gd \
        mysqli \
        pdo \
        pdo_mysql \
    && curl -sLS https://getcomposer.org/installer | php -- --install-dir=/usr/bin/ --filename=composer && composer install -d /var/www/html/ \
    && curl -sLS https://github.com/PHPOffice/PHPExcel/archive/refs/tags/1.8.2.zip -o /tmp/PHPExcel-1.8.2.zip && unzip /tmp/PHPExcel-1.8.2.zip /var/www/html && mv /var/www/html/PHPExcel-1.8.2 /var/www/html/PHPExcel

# Clean up to reduce image size
RUN apt-get clean && rm -rf /var/lib/apt/lists/*

# Install Xdebug (compatible version)
RUN pecl install xdebug-3.1.6 \
    && docker-php-ext-enable xdebug

# Enable Apache modules
RUN a2enmod rewrite

# Initialization script
COPY init-app.sh /usr/local/bin/init-app.sh
RUN chmod +x /usr/local/bin/init-app.sh

# Set working directory
WORKDIR /var/www/html

# Ensure Apache has permissions
RUN chown -R www-data:www-data /var/www/html
RUN chmod -R 775 /var/www/html

# Allow .htaccess overrides (if needed, you can use your own vhost config)
RUN sed -i 's|AllowOverride None|AllowOverride All|' /etc/apache2/apache2.conf

# Start init script and Apache
ENTRYPOINT ["/usr/local/bin/init-app.sh"]
CMD ["apache2-foreground"]
