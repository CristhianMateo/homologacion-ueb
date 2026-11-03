FROM php:8.5-apache-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev libonig-dev libicu-dev libzip-dev unzip gosu libpng-dev libjpeg62-turbo-dev libfreetype6-dev python3 python3-venv libreoffice-writer fonts-liberation fonts-crosextra-carlito fonts-dejavu-core \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql mbstring intl zip bcmath pcntl gd \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/html
COPY . .
ENV PDF_SIGNATURE_PYTHON=/opt/pdf-signing/bin/python
RUN python3 -m venv /opt/pdf-signing && /opt/pdf-signing/bin/pip install --no-cache-dir -r requirements-signing.txt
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
