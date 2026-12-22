# syntax=docker/dockerfile:1
# =====================================================================
# PedidosYa Local — API Laravel (PHP-FPM 8.4) · Sprint 7: imagen endurecida
#
#  Etapa 1  ext-builder  Compila pdo_pgsql, pgsql, redis, intl, gd, zip...
#                        con compiladores y cabeceras (.build-deps).
#  Etapa 2  builder      Composer instala SOLO dependencias de producción
#                        (--no-dev) y genera el autoloader optimizado.
#  Etapa 3  test         (opcional) builder + dependencias de desarrollo para
#                        correr PHPUnit: docker compose --profile test run --rm tests
#  Etapa 4  runtime      Imagen final: PHP-FPM Alpine + librerías de ejecución.
#                        Copia SOLO las extensiones compiladas, el código
#                        necesario y vendor/. Sin compiladores, sin Composer,
#                        sin tests ni documentación. Corre como "appuser".
# =====================================================================

ARG PHP_VERSION=8.4

# ---------------------------------------------------------------------
# Etapa 1: compilación de extensiones de PHP
# ---------------------------------------------------------------------
FROM php:${PHP_VERSION}-fpm-alpine AS ext-builder

RUN apk add --no-cache --virtual .build-deps $PHPIZE_DEPS linux-headers \
        postgresql-dev libzip-dev libpng-dev icu-dev \
    && apk add --no-cache libpq libzip libpng icu-libs \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql zip gd intl bcmath pcntl opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /tmp/pear

# ---------------------------------------------------------------------
# Etapa 2: dependencias de Composer (solo producción)
# ---------------------------------------------------------------------
FROM ext-builder AS builder

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /build

# Capa cacheable: solo se reinstala si cambian composer.json / composer.lock
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

# Código de la aplicación (lo que no sirve en producción se filtra en .dockerignore)
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction

# ---------------------------------------------------------------------
# Etapa 3: pruebas (NO forma parte de la imagen de producción)
# ---------------------------------------------------------------------
FROM builder AS test

RUN composer install --no-interaction --no-progress --prefer-dist \
    && addgroup -S -g 10001 appuser && adduser -S -D -H -u 10001 -G appuser appuser \
    && chown -R appuser:appuser storage bootstrap/cache

USER appuser
CMD ["vendor/bin/phpunit"]

# ---------------------------------------------------------------------
# Etapa 4: runtime (imagen final de producción)
# ---------------------------------------------------------------------
FROM php:${PHP_VERSION}-fpm-alpine AS runtime

LABEL org.opencontainers.image.title="pedidosya-local-api" \
      org.opencontainers.image.description="API Laravel multitenant de pedidos (PostgreSQL + Redis)"

# Solo librerías de EJECUCIÓN (sin -dev, sin gcc, sin make)
#  fcgi -> cgi-fcgi, usado por el healthcheck para hablar con PHP-FPM
RUN apk add --no-cache libpq libzip libpng icu-libs fcgi

# Extensiones ya compiladas y sus .ini, traídas de la etapa 1
COPY --from=ext-builder /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=ext-builder /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-pedidosya.conf

# Usuario y grupo de sistema sin privilegios (UID/GID fijos y conocidos)
RUN addgroup -S -g 10001 appuser \
    && adduser -S -D -H -u 10001 -G appuser -s /sbin/nologin appuser \
    # PHP-FPM ya no arranca como root: se quitan "user/group" del pool por defecto
    && sed -i -e '/^user = /d' -e '/^group = /d' /usr/local/etc/php-fpm.d/www.conf

WORKDIR /var/www/html

# Código de SOLO LECTURA para appuser (dueño root, permisos 755/644):
# aunque alguien comprometa PHP, no puede modificar el código ni vendor/.
COPY --from=builder /build/app ./app
COPY --from=builder /build/bootstrap ./bootstrap
COPY --from=builder /build/config ./config
COPY --from=builder /build/database ./database
COPY --from=builder /build/public ./public
COPY --from=builder /build/resources ./resources
COPY --from=builder /build/routes ./routes
COPY --from=builder /build/vendor ./vendor
COPY --from=builder /build/docs/openapi.yaml ./docs/openapi.yaml
COPY --from=builder /build/artisan /build/composer.json ./

# Escritura SOLO donde Laravel la necesita: storage/ y bootstrap/cache/
COPY --from=builder --chown=appuser:appuser /build/storage ./storage
RUN chown appuser:appuser bootstrap/cache \
    && chmod 0775 bootstrap/cache \
    && mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions \
                storage/framework/views storage/logs \
    && chown -R appuser:appuser storage

COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/entrypoint
# Quita CRLF si Git los agregó en Windows
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint

USER appuser

EXPOSE 9000
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm", "-F"]
