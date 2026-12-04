FROM node:24-alpine AS frontend
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY resources ./resources
COPY vite.config.js ./
RUN npm run build

FROM composer:2 AS composer
FROM php:8.2-apache
RUN apt-get update && apt-get install -y --no-install-recommends libzip-dev libonig-dev libxml2-dev libcurl4-openssl-dev unzip \
    && docker-php-ext-install pdo_mysql mbstring zip dom curl \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
ARG LOCAL_UID=1000
ARG LOCAL_GID=1000
RUN groupmod -o -g "${LOCAL_GID}" www-data && usermod -o -u "${LOCAL_UID}" -g www-data www-data
WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-scripts --no-autoloader
COPY . .
COPY --from=frontend /app/public/build ./public/build
RUN composer dump-autoload --no-dev --optimize --no-scripts \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private \
    && chown -R www-data:www-data storage bootstrap/cache
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/mustirapi.ini
# Queue workers need signals for timeout handling and graceful shutdown.
RUN docker-php-ext-install pcntl
COPY docker/entrypoint.sh /usr/local/bin/mustirapi-entrypoint
ENTRYPOINT ["bash", "/usr/local/bin/mustirapi-entrypoint"]
CMD ["apache2-foreground"]
