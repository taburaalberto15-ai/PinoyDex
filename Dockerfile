
FROM php:8.3-apache

# Install PHP extensions required by PinoyDex
RUN docker-php-ext-install pdo pdo_mysql mysqli

# Enable Apache rewrite module
RUN a2enmod rewrite

# Configure Apache to listen on Render's default port
RUN sed -i 's/Listen 80/Listen 10000/' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:10000>/' /etc/apache2/sites-available/000-default.conf

# Copy project files
COPY . /var/www/html/

# Install TiDB SSL certificate
RUN cp /var/www/html/config/certs/isrgrootx1.pem /etc/ssl/certs/isrgrootx1.pem

# Set permissions
RUN chown -R www-data:www-data /var/www/html

EXPOSE 10000
