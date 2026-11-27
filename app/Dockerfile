FROM php:8.4-apache

RUN docker-php-ext-install mysqli
COPY index.php device_status.php db.php device_view.php history.php /var/www/html/
