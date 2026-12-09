
FROM php:8.3-apache

# Install PHP extensions required by PinoyDex
RUN docker-php-ext-install pdo pdo_mysql mysqli

# Enable Apache rewrite module
RUN a2enmod rewrite

# Copy project files into Apache web directory
COPY . /var/www/html/

# Set Apache document root permissions
RUN chown -R www-data:www-data /var/www/html

EXPOSE 80
