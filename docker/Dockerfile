# One image runs the website, the worker, the clock and the page renderer. compose.yml starts each one.
FROM node:22-alpine AS screens
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY . .
RUN npm run build

FROM serversideup/php:8.3-fpm-nginx
USER root
RUN install-php-extensions intl gd redis pdo_pgsql zip pcntl && apt-get update && apt-get install -y --no-install-recommends nodejs && rm -rf /var/lib/apt/lists/*
USER www-data
WORKDIR /var/www/html
ENV PHP_OPCACHE_ENABLE=1 PHP_UPLOAD_MAX_FILE_SIZE=25M PHP_POST_MAX_SIZE=26M PHP_MEMORY_LIMIT=512M
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist
COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=screens /app/public/build public/build
COPY --chown=www-data:www-data --from=screens /app/bootstrap/ssr bootstrap/ssr
RUN mkdir -p storage/framework/views storage/framework/cache/data storage/framework/sessions storage/logs storage/app/private storage/app/public bootstrap/cache && composer dump-autoload --optimize --no-dev
