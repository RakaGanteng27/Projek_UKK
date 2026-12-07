FROM php:8.3-apache

RUN docker-php-ext-install pdo pdo_mysql \
    && a2enmod rewrite \
    && printf "output_buffering = 4096\nupload_max_filesize = 8M\npost_max_size = 10M\n" > /usr/local/etc/php/conf.d/app.ini

WORKDIR /var/www/html
COPY . /var/www/html/

RUN mkdir -p /var/www/html/uploads/bukti_transfer /var/www/html/uploads/foto_profil \
    && chown -R www-data:www-data /var/www/html/uploads \
    && chmod -R 775 /var/www/html/uploads

EXPOSE 8080

CMD ["sh", "-c", "PORT_VAL=${PORT:-8080}; sed -i \"s/Listen 80/Listen ${PORT_VAL}/g\" /etc/apache2/ports.conf; sed -i \"s/<VirtualHost \\*:80>/<VirtualHost *:${PORT_VAL}>/g\" /etc/apache2/sites-available/000-default.conf; apache2-foreground"]
