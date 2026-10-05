FROM php:8.5-apache-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev libonig-dev libicu-dev libzip-dev unzip gosu \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql mbstring intl zip bcmath pcntl \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/html
COPY . .
COPY apache-production.conf /etc/apache2/sites-available/000-default.conf
COPY php-production.ini /usr/local/etc/php/conf.d/production.ini
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
    storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader \
    && composer check-platform-reqs --no-dev \
    && sed -i 's/\r$//' docker-entrypoint.sh \
    && chmod +x docker-entrypoint.sh \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 80
ENTRYPOINT ["/var/www/html/docker-entrypoint.sh"]
CMD ["apache2-foreground"]
