FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json ./
RUN composer install --no-dev --no-scripts --prefer-dist --no-interaction --ignore-platform-reqs

FROM php:8.4-fpm-bookworm AS base
RUN apt-get update && apt-get install -y --no-install-recommends \
      librdkafka-dev libpq-dev libzip-dev unzip git \
    && pecl install rdkafka redis \
    && docker-php-ext-enable rdkafka redis \
    && docker-php-ext-install pdo_pgsql pgsql zip opcache \
    && rm -rf /var/lib/apt/lists/*
COPY docker/php/php.ini /usr/local/etc/php/conf.d/app.ini
WORKDIR /var/www
COPY --from=vendor /app/vendor ./vendor
COPY . .
RUN mkdir -p var && chown -R www-data:www-data var
USER www-data
EXPOSE 9000
CMD ["php-fpm"]