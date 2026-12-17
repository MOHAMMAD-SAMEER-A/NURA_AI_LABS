FROM php:8.2-apache

# Install system build/runtime dependencies
RUN apt-get update && apt-get install -y --no-install-recommends \
        ca-certificates \
        curl \
        git \
        libcurl4-openssl-dev \
        libssl-dev \
        pkg-config \
        unzip \
        zip \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql \
    && printf '\n\n\n\n\n\n\n\n' | pecl install mongodb-1.21.2 redis \
    && docker-php-ext-enable mongodb redis \
    && rm -rf /var/lib/apt/lists/*

# Install Composer 2
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Enable Apache modules required for .htaccess authorization forwarding and security headers
RUN a2enmod rewrite headers

# Allow .htaccess overrides in /var/www/html
RUN printf '<Directory /var/www/html>\n\tOptions -Indexes +FollowSymLinks\n\tAllowOverride All\n\tRequire all granted\n</Directory>\n' \
        > /etc/apache2/conf-available/nura-override.conf \
    && a2enconf nura-override

WORKDIR /var/www/html

# Copy application source into Apache document root
COPY . /var/www/html/

# Install PHP dependencies without dev packages inside /var/www/html/php
RUN composer install \
        --working-dir=/var/www/html/php \
        --no-dev \
        --optimize-autoloader \
        --no-interaction \
    && rm -rf /var/www/html/.git /var/www/html/submission_deliverables \
    && chown -R www-data:www-data /var/www/html

EXPOSE 80

# Support dynamic $PORT (e.g. Render, Railway) while defaulting to 80 locally
CMD ["sh", "-c", "PORT=${PORT:-80}; sed -ri \"s/^Listen [0-9]+/Listen ${PORT}/\" /etc/apache2/ports.conf && sed -ri \"s/<VirtualHost \\*:[0-9]+>/<VirtualHost *:${PORT}>/\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]
