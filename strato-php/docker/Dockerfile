FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libjpeg62-turbo-dev libpng-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install pdo_mysql gd \
    && apt-get clean \
    && a2enmod rewrite headers \
    && printf '<Directory /var/www/html>\n    AllowOverride All\n    Require all granted\n</Directory>\nServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-available/happyalmere.conf \
    && a2enconf happyalmere \
    && printf 'expose_php = Off\ndisplay_errors = Off\nlog_errors = On\nupload_max_filesize = 12M\npost_max_size = 13M\n' > /usr/local/etc/php/conf.d/happyalmere.ini

COPY public_html/ /var/www/html/
RUN chown -R www-data:www-data /var/www/html
