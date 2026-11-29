# syntax=docker/dockerfile:1

# ---------- base: runtime shared by dev and prod ----------
FROM dunglas/frankenphp:1-php8.4 AS base

WORKDIR /app

RUN install-php-extensions \
        amqp \
        apcu \
        gmp \
        intl \
        opcache \
        pdo_pgsql \
        zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --link docker/php/conf.d/app.ini $PHP_INI_DIR/conf.d/
COPY --link --chmod=755 docker/php/docker-entrypoint.sh /usr/local/bin/docker-entrypoint

# Plain HTTP inside the container; TLS terminates at the load balancer / reverse proxy.
ENV SERVER_NAME=":80" \
    COMPOSER_ALLOW_SUPERUSER=1

ENTRYPOINT ["docker-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]

HEALTHCHECK --interval=10s --timeout=3s --retries=5 \
    CMD php -r 'exit(false === @file_get_contents("http://localhost/health") ? 1 : 0);'

# ---------- dev: source is bind-mounted, debugging tools available ----------
FROM base AS dev

ENV APP_ENV=dev
RUN mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

# ---------- prod: immutable image with optimised autoloader ----------
FROM base AS prod

ENV APP_ENV=prod
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY --link docker/php/conf.d/app.prod.ini $PHP_INI_DIR/conf.d/

COPY --link composer.json composer.lock ./
COPY --link config/preload.php config/preload.php
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress --no-interaction

COPY --link . ./
RUN rm -rf docker tests client \
    && composer dump-autoload --classmap-authoritative --no-dev \
    && php bin/console cache:warmup \
    && chmod -R a+rX var
