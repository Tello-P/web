FROM php:8.4-fpm-alpine

RUN apk add --no-cache postgresql-dev icu-dev \
    && docker-php-ext-install pdo pdo_pgsql intl opcache

WORKDIR /srv/app

# Compose monta aquí un volumen, que hereda este propietario: sin esto nace de
# root y php-fpm (www-data) no puede escribir la caché.
RUN mkdir -p var && chown www-data:www-data var

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

CMD ["php-fpm"]
