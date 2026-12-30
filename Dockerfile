# Debian (glibc): con Alpine (musl), FrankenPHP genera los PDF mucho más lento
FROM dunglas/frankenphp:1-php8.3-bookworm AS base

WORKDIR /var/www/html

RUN install-php-extensions gd opcache soap && \
    mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

FROM base AS build-env

ENV APP_ENV prod
ENV COMPOSER_ALLOW_SUPERUSER=1

RUN apt-get update && apt-get install -y --no-install-recommends unzip

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# Install Packages
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-interaction --no-dev --no-autoloader --no-scripts --no-progress

COPY . .
RUN composer dump-autoload --optimize --no-dev --classmap-authoritative && \
    composer dump-env prod --empty && \
    find . -type f -name '*.md' -delete

FROM base

LABEL owner="Giancarlos Salas"
LABEL maintainer="me@giansalex.dev"

EXPOSE 8000

ENV SERVER_NAME :8000
ENV APP_ENV prod
ENV APP_SECRET c4136a0540553455b122461ab6923e9d
ENV CLIENT_TOKEN 123456
ENV SOL_USER 20161515648MODDATOS
ENV SOL_PASS MODDATOS
ENV CORS_ALLOW_ORIGIN .
ENV FE_URL https://e-beta.sunat.gob.pe/ol-ti-itcpfegem-beta/billService
ENV RE_URL https://e-beta.sunat.gob.pe/ol-ti-itemision-otroscpe-gem-beta/billService
ENV AUTH_URL https://gre-test.nubefact.com/v1
ENV API_URL https://gre-test.nubefact.com/v1
ENV CLIENT_ID test-85e5b0ae-255c-4891-a595-0b98c65c9854
ENV CLIENT_SECRET test-Hty/M6QshYvPgItX2P0+Kw==
ENV TRUSTED_PROXIES="127.0.0.1,REMOTE_ADDR"

COPY docker/config/* $PHP_INI_DIR/conf.d/
COPY --from=build-env /var/www/html .
RUN php bin/console cache:clear && \
    chmod -R 755 ./data
