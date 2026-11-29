
FROM php:8.2-apache

# Install kebutuhan PostgreSQL dan ekstensi PHP
RUN apt-get update && apt-get install -y \
    libpq-dev \
    libonig-dev \
    && docker-php-ext-install pdo_pgsql mbstring \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Aktifkan modul Apache
RUN a2enmod rewrite headers

# Atur Apache menggunakan port Render
RUN sed -i 's/Listen 80/Listen 10000/' /etc/apache2/ports.conf \
    && sed -i 's/:80>/:10000>/' /etc/apache2/sites-available/000-default.conf

# Salin seluruh project
COPY . /var/www/html/

# Atur izin folder website
RUN chown -R www-data:www-data /var/www/html

EXPOSE 10000

CMD ["apache2-foreground"]
