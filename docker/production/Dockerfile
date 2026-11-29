# Production images (ADR-25), built from the project root by docker-compose.prod.yml:
#
#   docker build -f docker/production/Dockerfile --target app -t i2wt-app .
#   docker build -f docker/production/Dockerfile --target web -t i2wt-web .
#
# `app` runs PHP-FPM and the queue worker. `web` is nginx with public/ and the built assets.

FROM php:8.4-fpm AS base
RUN apt-get update && apt-get install -y --no-install-recommends libicu-dev libzip-dev unzip \
 && docker-php-ext-install pdo_mysql bcmath intl zip pcntl opcache \
 && rm -rf /var/lib/apt/lists/*
WORKDIR /var/www/html

# Composer packages without dev tools
FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
 && rm /usr/bin/composer

# Vite build. Needs vendor/ because resources/css/app.css reads Laravel's pagination views.
FROM node:24.22.3-bookworm-slim AS assets
WORKDIR /var/www/html
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-fund --no-audit
COPY --from=vendor /var/www/html /var/www/html
RUN npm run build

FROM base AS app
COPY docker/production/php.ini /usr/local/etc/php/conf.d/zz-production.ini
COPY docker/production/entrypoint.sh /usr/local/bin/i2wt-entrypoint
COPY --from=vendor --chown=www-data:www-data /var/www/html /var/www/html
COPY --from=assets --chown=www-data:www-data /var/www/html/public/build /var/www/html/public/build
RUN chmod +x /usr/local/bin/i2wt-entrypoint \
 && mkdir -p storage/app/private storage/app/public storage/framework/cache storage/framework/sessions \
    storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache
# Artisan and PHP-FPM run as the same user, so cached files stay writable (KN-13)
USER www-data
ENTRYPOINT ["i2wt-entrypoint"]
CMD ["php-fpm"]

FROM nginx:1.27-alpine AS web
COPY docker/production/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=vendor /var/www/html/public /var/www/html/public
COPY --from=assets /var/www/html/public/build /var/www/html/public/build
