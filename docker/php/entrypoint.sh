#!/bin/sh
# Punto de entrada común para api, worker y scheduler.
# Corre como appuser (no root). Variables: ver .env.example.
set -eu

cd /var/www/html
ROLE="${CONTAINER_ROLE:-api}"

log() { echo "[entrypoint:${ROLE}] $*"; }

# --- APP_KEY -----------------------------------------------------------------
# Si .env no trae APP_KEY, se genera UNA sola vez y se guarda en el volumen
# nombrado de storage (compartido por api, worker y scheduler). Así el
# despliegue limpio funciona con solo "cp .env.example .env" y la clave nunca
# se sube a Git.
if [ -z "${APP_KEY:-}" ]; then
    KEY_FILE="storage/app/private/.app_key"
    if [ ! -s "$KEY_FILE" ]; then
        if [ "$ROLE" = "api" ]; then
            log "APP_KEY vacía: generando una nueva en el volumen de storage"
            umask 077
            php artisan key:generate --show --no-ansi > "${KEY_FILE}.tmp"
            mv "${KEY_FILE}.tmp" "$KEY_FILE"
        else
            log "Esperando a que la API genere APP_KEY..."
            i=0
            while [ ! -s "$KEY_FILE" ] && [ "$i" -lt 60 ]; do sleep 1; i=$((i + 1)); done
        fi
    fi
    APP_KEY="$(cat "$KEY_FILE")"
    export APP_KEY
fi

# --- Caché de configuración, rutas, vistas y eventos -------------------------
if [ "${RUN_OPTIMIZE:-true}" = "true" ]; then
    php artisan optimize --no-ansi >/dev/null
    log "configuración y rutas cacheadas"
else
    php artisan optimize:clear --no-ansi >/dev/null || true
fi

# --- Migraciones y datos demo (solo la API) ----------------------------------
if [ "$ROLE" = "api" ]; then
    if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
        log "ejecutando migraciones"
        php artisan migrate --force --no-ansi
    fi
    if [ "${SEED_DEMO_DATA:-false}" = "true" ]; then
        log "cargando datos de demostración (seeder idempotente)"
        php artisan db:seed --force --no-ansi
    fi
fi

log "iniciando: $*"
exec "$@"
