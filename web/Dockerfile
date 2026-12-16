FROM php:8.2-apache

# gammu (SMS), outils pour composer
RUN apt-get update \
 && apt-get install -y --no-install-recommends gammu unzip git tzdata \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install pdo_mysql \
 && usermod -aG dialout www-data

# PHPMailer installé hors du dossier web
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www
RUN composer require --no-interaction --no-progress phpmailer/phpmailer:^6.9

# Réglages PHP
RUN { \
      echo "max_execution_time = 180"; \
      echo "upload_max_filesize = 8M"; \
      echo "expose_php = Off"; \
    } > /usr/local/etc/php/conf.d/alarme.ini

COPY entrypoint.sh /usr/local/bin/alarme-entrypoint
RUN chmod +x /usr/local/bin/alarme-entrypoint

WORKDIR /var/www/html
ENTRYPOINT ["alarme-entrypoint"]
CMD ["apache2-foreground"]
