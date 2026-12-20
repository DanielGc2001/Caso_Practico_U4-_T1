#!/bin/sh
# Healthcheck de la API: pide GET /api/health directamente a PHP-FPM (FastCGI)
# y exige "status":"ok" (Laravel comprobó PostgreSQL y Redis).
# "env -i" envía solo los parámetros FastCGI necesarios (no el entorno completo).
set -eu

env -i \
SCRIPT_NAME=/index.php \
SCRIPT_FILENAME=/var/www/html/public/index.php \
REQUEST_METHOD=GET \
REQUEST_URI=/api/health \
QUERY_STRING= \
SERVER_NAME=localhost \
HTTP_HOST=localhost \
HTTP_ACCEPT=application/json \
    "$(command -v cgi-fcgi)" -bind -connect 127.0.0.1:9000 | grep -q '"status":"ok"'
