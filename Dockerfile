# syntax=docker/dockerfile:1
# Image produksi/development Meowtopia Backend (Laravel 11, PHP 8.3, Apache).
# Satu image dipakai untuk 3 peran: web (app), scheduler, dan queue worker.

FROM php:8.3-apache-bookworm

ARG DEBIAN_FRONTEND=noninteractive

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libpq-dev libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev \
        libfreetype6-dev libwebp-dev unzip curl \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql pgsql gd exif intl zip bcmath pcntl opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get purge -y --auto-remove libpq-dev libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libwebp-dev \
    && apt-get install -y --no-install-recommends libpq5 libicu72 libzip4 libpng16-16 libjpeg62-turbo libfreetype6 libwebp7 \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN a2enmod rewrite headers remoteip \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-meowtopia.ini"

WORKDIR /var/www/html

# Install dependency dulu supaya layer ini ter-cache selama composer.lock tidak berubah.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/meowtopia-entrypoint
RUN chmod +x /usr/local/bin/meowtopia-entrypoint

ARG APP_VERSION=dev
ENV APP_VERSION=${APP_VERSION}

EXPOSE 80
HEALTHCHECK --interval=15s --timeout=5s --start-period=40s --retries=5 \
    CMD if [ "${CONTAINER_ROLE:-app}" = "app" ]; then curl -fsS http://127.0.0.1/up >/dev/null; else exit 0; fi

ENTRYPOINT ["meowtopia-entrypoint"]
CMD ["apache2-foreground"]
