FROM php:8.3-fpm-alpine AS base
RUN apk add --no-cache fcgi \
    && docker-php-ext-install -j"$(nproc)" opcache pcntl
COPY docker/php/healthcheck.sh /usr/local/bin/healthcheck
WORKDIR /app
HEALTHCHECK --interval=10s --timeout=5s --start-period=30s --start-interval=1s CMD ["healthcheck"]

FROM base AS dev
RUN apk add --no-cache --virtual .build $PHPIZE_DEPS \
    && pecl install pcov \
    && docker-php-ext-enable pcov \
    && apk del .build
# Без этого pcov считает только src/ и не видит движок.
RUN echo 'pcov.directory = /app' > $PHP_INI_DIR/conf.d/pcov.ini

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
COPY packages packages
# Карта классов строится здесь, поэтому нужен и код приложения.
COPY src src
# Движок подключён по пути: в образ его нужно скопировать, а не сослаться.
RUN COMPOSER_MIRROR_PATH_REPOS=1 composer install --no-dev --no-scripts --no-interaction --no-progress --classmap-authoritative

FROM base AS prod
ENV APP_ENV=prod
COPY docker/php/prod.ini $PHP_INI_DIR/conf.d/prod.ini
COPY docker/php/fpm.conf /usr/local/etc/php-fpm.d/zz-poka.conf
# По composer.json Symfony находит корень проекта.
COPY .env composer.json ./
COPY bin bin
COPY config config
COPY public public
COPY src src
COPY --from=vendor /app/vendor vendor
RUN php bin/console cache:warmup && chown -R www-data:www-data var
