FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-scripts --prefer-dist --no-interaction --ignore-platform-reqs

FROM php:8.4-fpm-bookworm AS base
RUN apt-get update && apt-get install -y --no-install-recommends \
      librdkafka-dev libpq-dev libzip-dev libicu-dev unzip git \
    && pecl install rdkafka redis \
    && docker-php-ext-enable rdkafka redis \
    && docker-php-ext-install pdo_pgsql pgsql zip opcache intl pcntl bcmath \
    && rm -rf /var/lib/apt/lists/*
# uid 1000 совпадает с пользователем хоста в WSL — иначе нет прав на var/cache
RUN usermod -u 1000 www-data && groupmod -g 1000 www-data
COPY docker/php/php.ini /usr/local/etc/php/conf.d/app.ini
WORKDIR /var/www
COPY --from=vendor /app/vendor ./vendor
COPY . .
RUN mkdir -p var && chown -R www-data:www-data var
USER www-data
EXPOSE 9000
CMD ["php-fpm"]
