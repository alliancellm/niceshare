FROM php:8.2-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
    libzip-dev libsqlite3-dev \
    && docker-php-ext-install -j$(nproc) mysqli pdo pdo_mysql pdo_sqlite zip \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Enable .htaccess overrides in DocumentRoot
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

# Sensible upload limits for self-hosted VPS usage
RUN printf "upload_max_filesize=100M\npost_max_size=105M\ndisplay_errors=Off\ndate.timezone=Europe/Istanbul\n" \
    > /usr/local/etc/php/conf.d/niceshare.ini

WORKDIR /var/www/html
COPY . /var/www/html

RUN mkdir -p /var/www/html/uploads /var/www/html/data /var/www/html/archives \
    && chown -R www-data:www-data /var/www/html

EXPOSE 80
