# syntax=docker/dockerfile:1
#
# Production image. The old Dockerfile ran `php artisan serve`, which is a
# single-process development server: it handles one request at a time, it is
# slow, and Laravel itself warns against it. This one is PHP-FPM behind nginx,
# built in stages so the final image carries no dev dependencies.

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-scripts

FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY resources ./resources
COPY vite.config.js tailwind.config.js postcss.config.js ./
RUN npm run build

FROM php:8.3-fpm-alpine AS runtime

# Extensions the app actually needs: pdo_mysql/pdo_pgsql for the database,
# bcmath and intl for money and Arabic formatting, gd for the card images,
# opcache for speed.
RUN apk add --no-cache \
        libpng-dev libjpeg-turbo-dev freetype-dev icu-dev oniguruma-dev \
        libzip-dev nginx supervisor \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql pdo_pgsql bcmath intl gd zip opcache \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps \
    && rm -rf /var/cache/apk/*

COPY docker/php.ini /usr/local/etc/php/conf.d/99-app.ini
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisord.conf

WORKDIR /var/www/html

COPY --from=vendor --chown=www-data:www-data /app /var/www/html
COPY --from=assets --chown=www-data:www-data /app/public/build /var/www/html/public/build
COPY --chown=www-data:www-data docker/entrypoint.sh /usr/local/bin/entrypoint
COPY --chown=www-data:www-data docker/queue-worker.sh /usr/local/bin/queue-worker

RUN chmod +x /usr/local/bin/entrypoint /usr/local/bin/queue-worker \
    && mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data

EXPOSE 8080

# The load balancer gets a real answer, not a TCP handshake: the endpoint checks
# the database and the cache before it says it is healthy.
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD php artisan health:check --quiet || exit 1

ENTRYPOINT ["entrypoint"]
CMD ["supervisord", "-c", "/etc/supervisord.conf"]
