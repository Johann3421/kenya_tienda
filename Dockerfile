FROM php:8.3-apache

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public \
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_MEMORY_LIMIT=-1

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Dependencias de runtime y extensiones PHP (sin paquetes -dev, Python ni Chromium)
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip cron \
    && install-php-extensions \
        bcmath \
        exif \
        gd \
        intl \
        opcache \
        pcntl \
        pdo_mysql \
        pdo_pgsql \
        zip \
    && a2enmod rewrite headers expires \
    && echo "ServerName localhost" >> /etc/apache2/apache2.conf \
    && sed -ri -e "s!/var/www/html!${APACHE_DOCUMENT_ROOT}!g" /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

# Capa cacheable de Composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts --no-autoloader --ignore-platform-reqs

# Código de la aplicación (todo lo que está debajo corre en cada cambio)
COPY . .
COPY docker/000-default.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/99-kenya.ini
COPY docker/entrypoint.sh /usr/local/bin/kenya-entrypoint

RUN composer dump-autoload --optimize --no-interaction \
    && chmod +x /usr/local/bin/kenya-entrypoint \
    && mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

# Cron para el scheduler de Laravel (cada lunes sync:fichas)
COPY docker/scheduler-cron /etc/cron.d/kenya-scheduler
RUN chmod 0644 /etc/cron.d/kenya-scheduler

EXPOSE 80

ENTRYPOINT ["kenya-entrypoint"]
CMD ["apache2-foreground"]
