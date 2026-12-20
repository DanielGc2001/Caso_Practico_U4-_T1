# syntax=docker/dockerfile:1
#
# Imagen endurecida del backend Laravel (API + Worker + Scheduler) y del
# servidor web Nginx. Construcción multi-etapa:
#
#   vendor   → Composer instala dependencias PHP SIN paquetes de desarrollo
#   assets   → Node compila CSS/JS con Vite (solo se copia public/build)
#   builder  → compila extensiones PHP (pdo_pgsql, redis, intl, zip, pcntl...)
#   runtime  → PHP-FPM Alpine mínimo, sin compiladores, usuario no root
#   web      → Nginx sin privilegios que sirve public/ y pasa PHP a la API
#
ARG PHP_VERSION=8.4

############################################################################
# 1) vendor: dependencias de Composer (--no-dev --optimize-autoloader)
############################################################################
FROM composer:2 AS vendor
WORKDIR /app

# Primero solo los manifiestos: la capa se cachea mientras no cambien.
COPY src/composer.json src/composer.lock ./
RUN composer install \
        --no-dev --no-scripts --no-autoloader \
        --no-interaction --no-progress --prefer-dist \
        --ignore-platform-reqs

COPY src/ ./
RUN composer dump-autoload --no-dev --optimize --no-scripts

############################################################################
# 2) assets: compilación de Vite / Tailwind (solo queda public/build)
############################################################################
FROM node:22-alpine AS assets
WORKDIR /app

COPY src/package.json src/package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY src/ ./
# Tailwind escanea las vistas de paginación de vendor/
COPY --from=vendor /app/vendor ./vendor
RUN npm run build

############################################################################
# 3) builder: compilación de extensiones PHP (herramientas pesadas)
############################################################################
FROM php:${PHP_VERSION}-fpm-alpine AS builder

RUN apk add --no-cache $PHPIZE_DEPS linux-headers \
        postgresql-dev icu-dev libzip-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip opcache pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis

############################################################################
# 4) runtime: imagen final mínima, sin compiladores y sin root
############################################################################
FROM php:${PHP_VERSION}-fpm-alpine AS runtime

LABEL org.opencontainers.image.title="hotel-saas-app" \
      org.opencontainers.image.description="Backend Laravel multitenant de reservas (API, worker y scheduler)"

# Solo librerías de ejecución (no los paquetes -dev ni gcc/make).
# fcgi aporta cgi-fcgi para el healthcheck contra PHP-FPM.
RUN apk add --no-cache libpq icu-libs libzip fcgi

# Extensiones ya compiladas en la etapa builder.
COPY --from=builder /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=builder /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php/php.ini      /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/www.conf     /usr/local/etc/php-fpm.d/zz-www.conf
COPY docker/php/entrypoint.sh  /usr/local/bin/entrypoint
COPY docker/php/healthcheck.sh /usr/local/bin/healthcheck

# Usuario y grupo de sistema dedicados (sin shell, sin home).
RUN addgroup -S -g 10001 appgroup \
    && adduser -S -D -H -u 10001 -G appgroup -s /sbin/nologin appuser

WORKDIR /var/www/html

# El código pertenece a root y es de solo lectura para appuser.
COPY src/ ./
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

# Permisos mínimos: appuser solo puede escribir en storage/ y bootstrap/cache/.
RUN chmod 0755 /usr/local/bin/entrypoint /usr/local/bin/healthcheck \
    && mkdir -p storage/app/private storage/app/public \
                storage/framework/cache/data storage/framework/sessions \
                storage/framework/views storage/framework/testing \
                storage/logs bootstrap/cache \
    && php artisan package:discover --ansi \
    && chown -R appuser:appgroup storage bootstrap/cache \
    && chmod -R u=rwX,g=rwX,o= storage bootstrap/cache

USER appuser:appgroup

EXPOSE 9000
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm", "-F"]

############################################################################
# 5) web: Nginx sin privilegios (escucha en 8080, usuario nginx uid 101)
############################################################################
FROM nginxinc/nginx-unprivileged:stable-alpine AS web

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=runtime /var/www/html/public /var/www/html/public

EXPOSE 8080
