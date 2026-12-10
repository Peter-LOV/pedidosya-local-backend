# syntax=docker/dockerfile:1
# ------------------------------------------------------------------
# PedidosYa Local — imagen PHP-FPM 8.4 para PostgreSQL
#
# Decisiones contra la LATENCIA AL LEVANTAR (cold start):
#  1. Dependencias instaladas en una etapa aparte y con autoloader
#     "classmap-authoritative": PHP no busca archivos en disco al cargar clases.
#  2. OPcache activado sin validar timestamps: el código se compila UNA vez.
#  3. php artisan optimize en el entrypoint: config, rutas, eventos y vistas
#     quedan cacheados antes de recibir la primera petición.
#  4. El entrypoint espera a PostgreSQL, migra y hace warm-up (conexión a BD,
#     Redis y caché de tenants) ANTES de abrir el puerto 9000.
# ------------------------------------------------------------------

FROM php:8.4-fpm-alpine AS base

# libpq = librería cliente de PostgreSQL que usa pdo_pgsql (no depende de la versión de Alpine)
RUN apk add --no-cache libpq libzip libpng icu-libs fcgi su-exec \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev libzip-dev libpng-dev icu-dev linux-headers \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql zip gd intl bcmath pcntl opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps

COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# ---------- dependencias (capa cacheable) ----------
FROM base AS vendor
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

# ---------- aplicación ----------
FROM base AS app
COPY --from=vendor /var/www/html/vendor ./vendor
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/entrypoint
# Quita los CRLF de Windows (si Git los agregó) y lo hace ejecutable
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint && chmod +x /usr/local/bin/entrypoint

EXPOSE 9000
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]