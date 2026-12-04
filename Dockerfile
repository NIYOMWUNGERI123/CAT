FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql \
    && a2enmod headers

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf
RUN sed -ri 's/Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
    && sed -ri 's/<VirtualHost \*:80>/<VirtualHost *:8080>/' /etc/apache2/sites-available/000-default.conf \
    && printf 'session.save_path=/tmp\n' > /usr/local/etc/php/conf.d/fieldstock.ini

WORKDIR /var/www/html
COPY --chown=www-data:www-data app/ ./app/
COPY --chown=www-data:www-data public/ ./public/

RUN find /var/www/html -type d -exec chmod 0750 {} \; \
    && find /var/www/html -type f -exec chmod 0640 {} \; \
    && chmod 0750 /var/www/html/public

EXPOSE 8080
