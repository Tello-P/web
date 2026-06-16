FROM php:8.3-fpm-alpine

RUN apk add --no-cache postgresql-dev icu-dev \
    && docker-php-ext-install pdo pdo_pgsql intl opcache

WORKDIR /srv/app

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

CMD ["php-fpm"]
