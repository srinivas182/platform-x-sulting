# One image runs the web server, the queue worker and the page renderer.
FROM node:22-alpine AS screens
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY . .
RUN npm run build

FROM serversideup/php:8.3-fpm-nginx
USER root
RUN install-php-extensions intl gd redis pdo_pgsql && apt-get update && apt-get install -y --no-install-recommends nodejs && rm -rf /var/lib/apt/lists/*
USER www-data
WORKDIR /var/www/html
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist
COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=screens /app/public/build public/build
COPY --chown=www-data:www-data --from=screens /app/bootstrap/ssr bootstrap/ssr
RUN composer dump-autoload --optimize
